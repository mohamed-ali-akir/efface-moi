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
use App\Services\SecurityLog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/*
 * Matrice d'accès (mode structure) : pour chaque ressource et chaque acteur, le code HTTP attendu.
 *
 * Acteurs : l'agent auteur, un autre agent, un admin (il voit tous les dossiers d'usagers de l'instance mais ne les
 * modifie pas, et ne voit pas le travail des agents : demandes, recherches, résultats), l'auteur une fois désactivé,
 * l'auteur dont l'adresse n'est plus vérifiée, et un visiteur non connecté.
 */

beforeEach(function () {
    config(['app.mode' => 'structure']);
    Storage::fake('local');
});

/**
 * Jeu de données : un auteur et une ressource de chaque sorte lui appartenant, plus un organisme dont il a saisi
 * le contact (en attente de vérification) et une ligne du journal de sécurité.
 *
 * @return array{author: User, beneficiary: Beneficiary, mandate: Mandate, request: ErasureRequest, scan: Scan, finding: Finding, organization: Organization}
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
    $organization = new Organization(['name' => 'Annuaire ajouté', 'domain' => 'annuaire-ajoute.test', 'category' => 'directory', 'privacy_email' => 'dpo@annuaire-ajoute.test']);
    $organization->forceFill(['created_by' => $author->id, 'user_created' => true])->save();
    app(SecurityLog::class)->record(SecurityLog::LOGIN, $author);

    return compact('author', 'beneficiary', 'mandate', 'request', 'scan', 'finding', 'organization');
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

const MATRIX_ACTORS = ['auteur', 'autre agent', 'admin', 'agent désactivé', 'agent non vérifié', 'invité'];

/*
 * [méthode, URI (gabarit), corps, codes attendus dans l'ordre de MATRIX_ACTORS :
 *  auteur, autre agent, admin, agent désactivé, agent non vérifié, invité]
 */
const MATRIX = [
    'usager : lire' => ['GET', '/api/beneficiaries/{beneficiary}', [], [200, 403, 200, 403, 403, 401]],
    'usager : lister' => ['GET', '/api/beneficiaries', [], [200, 200, 200, 403, 403, 401]],
    'usager : modifier' => ['PATCH', '/api/beneficiaries/{beneficiary}', ['phone' => '06 00 00 00 00'], [200, 403, 403, 403, 403, 401]],
    'usager : exporter' => ['GET', '/api/beneficiaries/{beneficiary}/export', [], [200, 403, 200, 403, 403, 401]],
    'usager : effacer' => ['DELETE', '/api/beneficiaries/{beneficiary}', [], [204, 403, 403, 403, 403, 401]],
    'mandat : téléverser' => ['POST', '/api/beneficiaries/{beneficiary}/mandates', [], [422, 403, 403, 403, 403, 401]],
    'mandat : consulter' => ['GET', '/api/beneficiaries/{beneficiary}/mandates/{mandate}', [], [200, 403, 200, 403, 403, 401]],
    'mandat : révoquer' => ['POST', '/api/beneficiaries/{beneficiary}/mandates/{mandate}/revoke', [], [200, 403, 403, 403, 403, 401]],
    'demande : lire' => ['GET', '/api/requests/{request}', [], [200, 403, 403, 403, 403, 401]],
    'demande : modifier' => ['PATCH', '/api/requests/{request}', ['subject' => 'Objet modifié par la matrice'], [200, 403, 403, 403, 403, 401]],
    'demande : marquer envoyée' => ['POST', '/api/requests/{request}/mark-sent', ['send_method' => 'email'], [200, 403, 403, 403, 403, 401]],
    'demande : supprimer' => ['DELETE', '/api/requests/{request}', [], [204, 403, 403, 403, 403, 401]],
    'recherche : lire' => ['GET', '/api/scans/{scan}', [], [200, 403, 403, 403, 403, 401]],
    'résultat : classer' => ['PATCH', '/api/findings/{finding}', ['status' => 'ignored'], [200, 403, 403, 403, 403, 401]],
    'organisme en attente : lister' => ['GET', '/api/organizations?search=Annuaire', [], [200, 200, 200, 403, 403, 401]],
    'organisme en attente : liste de modération' => ['GET', '/api/admin/organizations?status=pending', [], [403, 403, 200, 403, 403, 401]],
    'organisme en attente : valider' => ['POST', '/api/admin/organizations/{organization}/verify', ['privacy_email' => 'dpo@annuaire-ajoute.test', 'contact_source_url' => 'https://annuaire-ajoute.test/rgpd'], [403, 403, 200, 403, 403, 401]],
    'organisme en attente : refuser' => ['POST', '/api/admin/organizations/{organization}/reject', [], [403, 403, 200, 403, 403, 401]],
    'journal : consulter' => ['GET', '/api/admin/security-events', [], [403, 403, 200, 403, 403, 401]],
    'journal : exporter' => ['GET', '/api/admin/security-events/export', [], [403, 403, 200, 403, 403, 401]],
];

dataset('matrice', function () {
    foreach (MATRIX as $action => [$method, $template, $body, $codes]) {
        foreach (MATRIX_ACTORS as $i => $actor) {
            yield "{$action} / {$actor}" => [$method, $template, $body, $actor, $codes[$i]];
        }
    }
});

it('[C2.a] répond le code attendu pour chaque ressource et chaque acteur', function (string $method, string $template, array $body, string $actor, int $expected) {
    $world = matrixWorld();
    $uri = strtr($template, [
        '{beneficiary}' => $world['beneficiary']->id,
        '{mandate}' => $world['mandate']->id,
        '{request}' => $world['request']->id,
        '{scan}' => $world['scan']->id,
        '{finding}' => $world['finding']->id,
        '{organization}' => $world['organization']->id,
    ]);
    $user = matrixActor($actor, $world['author']);

    $client = $user === null ? $this : $this->actingAs($user);
    $response = $client->json($method, $uri, $body);

    expect($response->getStatusCode())->toBe($expected, "{$actor} → {$method} {$template}");

    // Une modification acceptée change vraiment la ressource ; refusée, elle la laisse intacte.
    if ($method === 'PATCH' && $template === '/api/requests/{request}') {
        expect($world['request']->fresh()->subject === $body['subject'])->toBe($expected === 200);
    }
    if ($method === 'PATCH' && $template === '/api/findings/{finding}') {
        expect($world['finding']->fresh()->status->value === $body['status'])->toBe($expected === 200);
    }
})->with('matrice')->group('C2.a');

it('[C2.a] montre les coordonnées d\'un organisme en attente à son auteur et à l\'admin, pas aux autres agents', function () {
    $world = matrixWorld();

    $find = fn (User $user) => collect($this->actingAs($user)->getJson('/api/organizations?search=Annuaire ajouté')->assertOk()->json())
        ->firstWhere('domain', 'annuaire-ajoute.test');

    expect($find($world['author']))->toMatchArray(['privacy_email' => 'dpo@annuaire-ajoute.test', 'contacts_hidden' => false])
        ->and($find(matrixActor('admin', $world['author'])))->toMatchArray(['privacy_email' => 'dpo@annuaire-ajoute.test', 'contacts_hidden' => false])
        ->and($find(matrixActor('autre agent', $world['author'])))->toMatchArray(['privacy_email' => null, 'contacts_hidden' => true]);
})->group('C2.a');

it('[C2.a] laisse l\'admin lister tous les dossiers d\'usagers de l\'instance, et l\'agent les siens seulement', function () {
    $world = matrixWorld();
    $other = User::factory()->create(['email_verified_at' => now()]);
    $others = Beneficiary::factory()->for($other)->create();
    $admin = matrixActor('admin', $world['author']);

    expect(collect($this->actingAs($admin)->getJson('/api/beneficiaries')->assertOk()->json())->pluck('id')->sort()->values()->all())
        ->toBe(collect([$world['beneficiary']->id, $others->id])->sort()->values()->all());
    $this->actingAs($other)->getJson('/api/beneficiaries')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $others->id);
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
