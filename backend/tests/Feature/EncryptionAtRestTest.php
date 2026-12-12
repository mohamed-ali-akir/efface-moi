<?php

use App\Enums\RequestStatus;
use App\Models\ErasureRequest;
use App\Models\RequestEvent;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/*
 * Chiffrement en base : le nom du compte, les lettres et l'historique ne doivent pas être lisibles
 * par quelqu'un qui obtiendrait une copie de la base sans APP_KEY.
 * On lit donc les colonnes avec DB::table (valeur brute), sans passer par les modèles.
 */

/** Valeur brute d'une colonne, telle qu'elle est stockée. */
function rawValue(string $table, int $id, string $column): ?string
{
    return DB::table($table)->where('id', $id)->value($column);
}

it('stocke chiffrés le nom du compte, la lettre et la note de réponse', function () {
    fromSpa()->postJson('/api/register', [
        'first_name' => 'Camille',
        'last_name' => 'Martin',
        'email' => 'camille@exemple.test',
        'password' => 'mot-de-passe-long',
        'password_confirmation' => 'mot-de-passe-long',
    ])->assertAccepted();
    $user = User::where('email', 'camille@exemple.test')->sole();
    expect($user->name)->toBe('Camille Martin');
    // L'espace de travail exige une adresse vérifiée (lien reçu par e-mail, simulé ici).
    $user->markEmailAsVerified();

    $id = $this->actingAs($user)->postJson('/api/requests', [
        'url' => 'https://annuaire.exemple.test/camille',
        'organization_id' => organization()->id,
        'data_types' => ['name'],
        'channel' => 'manual',
        'own_data_confirmed' => true,
    ])->assertCreated()->json('id');
    $this->actingAs($user)->postJson("/api/requests/{$id}/mark-sent")->assertOk();
    $this->actingAs($user)->postJson("/api/requests/{$id}/responses", ['outcome' => 'refused', 'note' => 'Refus reçu de M. Durand'])->assertOk();
    $event = RequestEvent::where('erasure_request_id', $id)->where('type', 'response_refused')->sole();

    // En base : rien de lisible.
    expect(rawValue('users', $user->id, 'name'))->not->toContain('Camille')->not->toContain('Martin')
        ->and(rawValue('erasure_requests', $id, 'subject'))->not->toContain('effacement')
        ->and(rawValue('erasure_requests', $id, 'body'))->not->toContain('Camille')->not->toContain('Martin')
        ->and(rawValue('request_events', $event->id, 'payload'))->not->toContain('Durand');

    // Par l'application : tout est relu normalement.
    $this->actingAs($user)->getJson("/api/requests/{$id}")
        ->assertOk()
        ->assertJsonPath('events.2.payload.note', 'Refus reçu de M. Durand');
    expect(ErasureRequest::findOrFail($id)->body)->toContain('Camille Martin')
        ->and(Crypt::decryptString(rawValue('users', $user->id, 'name')))->toBe('Camille Martin');
});

it('chiffre les données déjà en base, sans rien perdre, et sait revenir en arrière', function () {
    $migration = require database_path('migrations/2026_11_29_000003_encrypt_existing_personal_data.php');

    // Lignes « d'avant la migration » : écrites en clair, sans passer par les modèles.
    $userId = DB::table('users')->insertGetId([
        'name' => 'Zoé Lefèvre',
        'email' => 'zoe@exemple.test',
        'password' => 'x',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $lettre = "Madame, Monsieur,\n\nJe soussignée Zoé Lefèvre, 12 rue des Lilas, demande l'effacement…";
    $updatedAt = now()->subMonths(13)->startOfSecond();
    $requestId = DB::table('erasure_requests')->insertGetId([
        'user_id' => $userId,
        'organization_id' => organization()->id,
        'url' => 'https://annuaire.exemple.test/zoe',
        'data_types' => '["name"]',
        'legal_grounds' => '["art17_1_c"]',
        'channel' => 'manual',
        'status' => 'closed',
        'subject' => 'Demande d\'effacement — Zoé Lefèvre',
        'body' => $lettre,
        'created_at' => $updatedAt,
        'updated_at' => $updatedAt,
    ]);
    $withNote = DB::table('request_events')->insertGetId([
        'erasure_request_id' => $requestId,
        'type' => 'response_refused',
        'payload' => '{"note": "Refus de M. Durand, « données d\'intérêt public »"}',
        'occurred_at' => now(),
    ]);
    $withoutPayload = DB::table('request_events')->insertGetId([
        'erasure_request_id' => $requestId,
        'type' => 'closed',
        'payload' => null,
        'occurred_at' => now(),
    ]);
    // Une ligne déjà chiffrée (créée par l'application après la mise à jour du code).
    $recent = ErasureRequest::factory()->create(['body' => 'Lettre récente']);
    $recentRaw = rawValue('erasure_requests', $recent->id, 'body');

    $migration->up();

    // 1. Plus rien en clair, et la valeur stockée se déchiffre vers le texte exact d'origine.
    expect(rawValue('users', $userId, 'name'))->not->toContain('Lefèvre')
        ->and(Crypt::decryptString(rawValue('users', $userId, 'name')))->toBe('Zoé Lefèvre')
        ->and(rawValue('erasure_requests', $requestId, 'body'))->not->toContain('Lilas')
        ->and(Crypt::decryptString(rawValue('erasure_requests', $requestId, 'body')))->toBe($lettre)
        ->and(rawValue('erasure_requests', $requestId, 'subject'))->not->toContain('Zoé')
        ->and(rawValue('request_events', $withNote, 'payload'))->not->toContain('Durand')
        ->and(rawValue('request_events', $withoutPayload, 'payload'))->toBeNull();

    // 2. Les modèles relisent les anciennes lignes comme les nouvelles.
    expect(User::findOrFail($userId)->name)->toBe('Zoé Lefèvre')
        ->and(ErasureRequest::findOrFail($requestId)->subject)->toBe('Demande d\'effacement — Zoé Lefèvre')
        ->and(ErasureRequest::findOrFail($requestId)->body)->toBe($lettre)
        ->and(RequestEvent::findOrFail($withNote)->payload)->toBe(['note' => 'Refus de M. Durand, « données d\'intérêt public »'])
        ->and(RequestEvent::findOrFail($withoutPayload)->payload)->toBeNull();

    // 3. Une valeur déjà chiffrée n'est pas chiffrée une seconde fois, et updated_at ne bouge pas
    //    (la purge des demandes clôturées depuis 12 mois s'appuie dessus).
    expect(rawValue('erasure_requests', $recent->id, 'body'))->toBe($recentRaw)
        ->and(ErasureRequest::findOrFail($requestId)->updated_at->equalTo($updatedAt))->toBeTrue();

    // 4. Rejouer la migration (par exemple après une interruption) ne change rien.
    $afterFirstRun = rawValue('erasure_requests', $requestId, 'body');
    $migration->up();
    expect(rawValue('erasure_requests', $requestId, 'body'))->toBe($afterFirstRun);

    // 5. Retour en arrière : tout revient en clair, à l'identique, y compris la ligne récente.
    $migration->down();
    expect(rawValue('users', $userId, 'name'))->toBe('Zoé Lefèvre')
        ->and(rawValue('erasure_requests', $requestId, 'subject'))->toBe('Demande d\'effacement — Zoé Lefèvre')
        ->and(rawValue('erasure_requests', $requestId, 'body'))->toBe($lettre)
        ->and(json_decode(rawValue('request_events', $withNote, 'payload'), true))->toBe(['note' => 'Refus de M. Durand, « données d\'intérêt public »'])
        ->and(rawValue('request_events', $withoutPayload, 'payload'))->toBeNull()
        ->and(rawValue('erasure_requests', $recent->id, 'body'))->toBe('Lettre récente');

    // Et un second retour en arrière ne casse rien non plus.
    $migration->down();
    expect(rawValue('erasure_requests', $requestId, 'body'))->toBe($lettre);
});

it('accepte une lettre de la longueur maximale une fois chiffrée', function () {
    // 20 000 caractères accentués = 40 000 octets, environ 71 000 une fois chiffrés :
    // plus que les 65 535 octets d'une colonne "text" de MySQL, d'où la colonne "mediumText".
    $body = str_repeat('é', 20000);
    $request = ErasureRequest::factory()->create();

    $this->actingAs($request->user)->patchJson("/api/requests/{$request->id}", ['subject' => str_repeat('à', 255), 'body' => $body])
        ->assertOk();

    $request->refresh();
    expect($request->body)->toBe($body)
        ->and($request->subject)->toBe(str_repeat('à', 255))
        ->and(strlen(rawValue('erasure_requests', $request->id, 'body')))->toBeGreaterThan(65535)
        ->and($request->status)->toBe(RequestStatus::Draft);
});
