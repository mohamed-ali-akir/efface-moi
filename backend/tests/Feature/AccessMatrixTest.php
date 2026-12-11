<?php

use App\Enums\FindingSource;
use App\Enums\FindingStatus;
use App\Models\Beneficiary;
use App\Models\ErasureRequest;
use App\Models\Finding;
use App\Models\Mandate;
use App\Models\Organization;
use App\Models\Scan;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/*
 * Matrice d'accès (mode structure) : pour chaque ressource et chaque acteur, le code HTTP attendu.
 *
 * Acteurs : l'agent auteur, un autre agent, un admin (qui n'est pas l'auteur : il gère l'équipe, pas
 * les dossiers des usagers), un agent désactivé (même auteur), un agent dont l'adresse n'est pas
 * vérifiée, et un visiteur non connecté.
 * Le journal de sécurité n'existe pas encore (critère C3) : il rejoindra cette matrice avec lui.
 */

beforeEach(function () {
    config(['app.mode' => 'structure']);
    Storage::fake('local');
});

/**
 * Jeu de données : un auteur et une ressource de chaque sorte lui appartenant.
 *
 * @return array{author: User, beneficiary: Beneficiary, mandate: Mandate, request: ErasureRequest, scan: Scan, finding: Finding}
 */
function matrixWorld(): array
{
    $author = User::factory()->create(['email_verified_at' => now()]);
    $beneficiary = Beneficiary::factory()->for($author)->create();
    $mandate = Mandate::store(
        $beneficiary,
        UploadedFile::fake()->createWithContent('mandat.pdf', "%PDF-1.4\n%%EOF\n"),
        now()->subDays(3)->toDateString(),
        now()->addYear()->toDateString(),
    );
    $request = ErasureRequest::factory()->for($author)->manual()->create(['beneficiary_id' => $beneficiary->id]);
    $scan = $author->scans()->create(['trigger' => 'manual', 'beneficiary_id' => $beneficiary->id]);
    $finding = Finding::forceCreate([
        'user_id' => $author->id,
        'scan_id' => $scan->id,
        'source' => FindingSource::WebSearch,
        'url' => 'https://annuaire.exemple.test/fiche',
        'url_hash' => hash('sha256', 'annuaire.exemple.test/fiche'),
        'domain' => 'annuaire.exemple.test',
        'matched' => ['name'],
        'confidence' => 60,
        'status' => FindingStatus::New,
        'first_seen_at' => now(),
        'last_seen_at' => now(),
    ]);

    return compact('author', 'beneficiary', 'mandate', 'request', 'scan', 'finding');
}

/** Acteur appelant, créé à partir de l'auteur. Null = visiteur non connecté. */
function matrixActor(string $actor, User $author): ?User
{
    return match ($actor) {
        'auteur' => $author,
        'autre agent' => User::factory()->create(['email_verified_at' => now()]),
        'admin' => User::factory()->admin()->create(['email_verified_at' => now()]),
        'agent désactivé' => tap($author, fn (User $u) => $u->forceFill(['deactivated_at' => now()])->save()),
        'agent non vérifié' => tap($author, fn (User $u) => $u->forceFill(['email_verified_at' => null])->save()),
        'invité' => null,
    };
}

/*
 * [ressource et action, méthode, URI (gabarit), corps, code attendu pour l'auteur]
 * Les autres acteurs ont un code fixe : autre agent et admin 403, désactivé 403, non vérifié 403, invité 401.
 */
dataset('ressources', [
    'usager : lire' => ['GET', '/api/beneficiaries/{beneficiary}', [], 200],
    'usager : modifier' => ['PATCH', '/api/beneficiaries/{beneficiary}', ['phone' => '06 00 00 00 00'], 200],
    'usager : exporter' => ['GET', '/api/beneficiaries/{beneficiary}/export', [], 200],
    'usager : effacer' => ['DELETE', '/api/beneficiaries/{beneficiary}', [], 204],
    'mandat : téléverser' => ['POST', '/api/beneficiaries/{beneficiary}/mandates', [], 422],
    'mandat : consulter' => ['GET', '/api/beneficiaries/{beneficiary}/mandates/{mandate}', [], 200],
    'mandat : révoquer' => ['POST', '/api/beneficiaries/{beneficiary}/mandates/{mandate}/revoke', [], 200],
    'demande : lire' => ['GET', '/api/requests/{request}', [], 200],
    'demande : modifier' => ['PATCH', '/api/requests/{request}', ['url' => 'https://annuaire.exemple.test/autre'], 200],
    'demande : marquer envoyée' => ['POST', '/api/requests/{request}/mark-sent', ['send_method' => 'email'], 200],
    'demande : supprimer' => ['DELETE', '/api/requests/{request}', [], 204],
    'recherche : lire' => ['GET', '/api/scans/{scan}', [], 200],
    'résultat : classer' => ['PATCH', '/api/findings/{finding}', ['status' => 'ignored'], 200],
]);

dataset('acteurs', [
    'auteur' => ['auteur', null],
    'autre agent' => ['autre agent', 403],
    'admin' => ['admin', 403],
    'agent désactivé' => ['agent désactivé', 403],
    'agent non vérifié' => ['agent non vérifié', 403],
    'invité' => ['invité', 401],
]);

it('[C2.a] répond le code attendu pour chaque ressource et chaque acteur', function (string $method, string $template, array $body, int $authorStatus, string $actor, ?int $expected) {
    $world = matrixWorld();
    $uri = strtr($template, [
        '{beneficiary}' => $world['beneficiary']->id,
        '{mandate}' => $world['mandate']->id,
        '{request}' => $world['request']->id,
        '{scan}' => $world['scan']->id,
        '{finding}' => $world['finding']->id,
    ]);
    $user = matrixActor($actor, $world['author']);

    $client = $user === null ? $this : $this->actingAs($user);
    $response = $client->json($method, $uri, $body);

    expect($response->status())->toBe($expected ?? $authorStatus, "{$actor} → {$method} {$template}");
})->with('ressources')->with('acteurs')->group('C2.a');

it('[C2.a] masque à un autre agent les coordonnées d\'un organisme en attente de vérification', function () {
    $author = User::factory()->create(['email_verified_at' => now()]);
    $other = User::factory()->create(['email_verified_at' => now()]);
    Organization::factory()->create([
        'name' => 'Annuaire ajouté',
        'domain' => 'annuaire-ajoute.test',
        'privacy_email' => 'dpo@annuaire-ajoute.test',
        'created_by' => $author->id,
        'user_created' => true,
        'verified_at' => null,
    ]);

    $find = fn (User $user) => collect($this->actingAs($user)->getJson('/api/organizations?search=Annuaire ajouté')->assertOk()->json())
        ->firstWhere('domain', 'annuaire-ajoute.test');

    expect($find($author))->toMatchArray(['privacy_email' => 'dpo@annuaire-ajoute.test', 'contacts_hidden' => false])
        ->and($find($other))->toMatchArray(['privacy_email' => null, 'contacts_hidden' => true]);

    $this->app['auth']->forgetGuards();
    $this->getJson('/api/organizations')->assertUnauthorized();
})->group('C2.a');

it('[C2.b] cloisonne : un agent ne voit ni ne modifie le dossier d\'un autre, même en listant', function () {
    $world = matrixWorld();
    $other = User::factory()->create(['email_verified_at' => now()]);
    $mine = Beneficiary::factory()->for($other)->create();

    $this->actingAs($other)->getJson('/api/beneficiaries')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $mine->id);
    $this->actingAs($other)->getJson('/api/requests')->assertOk()->assertJsonMissing(['id' => $world['request']->id]);
    $this->actingAs($other)->getJson('/api/findings')->assertOk()->assertJsonMissing(['id' => $world['finding']->id]);
    $this->actingAs($other)->getJson('/api/scans')->assertOk()->assertJsonMissing(['id' => $world['scan']->id]);

    // Ni rédiger, ni chercher au nom de l'usager d'un autre agent.
    $this->actingAs($other)->postJson('/api/requests', [
        'url' => 'https://annuaire.exemple.test/x',
        'organization_id' => Organization::factory()->create()->id,
        'data_types' => ['name'],
        'channel' => 'manual',
        'beneficiary_id' => $world['beneficiary']->id,
    ])->assertUnprocessable()->assertJsonValidationErrors('beneficiary_id');
    $this->actingAs($other)->postJson('/api/scans', ['beneficiary_id' => $world['beneficiary']->id])
        ->assertUnprocessable()->assertJsonValidationErrors('beneficiary_id');

    // Ni passer par un mandat d'un autre usager.
    $this->actingAs($world['author'])
        ->getJson("/api/beneficiaries/{$world['beneficiary']->id}/mandates/".Mandate::store(
            $mine,
            UploadedFile::fake()->createWithContent('autre.pdf', "%PDF-1.4\n%%EOF\n"),
            now()->subDay()->toDateString(),
            now()->addYear()->toDateString(),
        )->id)
        ->assertNotFound();

    expect($world['beneficiary']->fresh())->not->toBeNull();
})->group('C2.b');
