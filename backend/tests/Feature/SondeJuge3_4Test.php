<?php

use App\Enums\DataType;
use App\Enums\FindingSource;
use App\Enums\FindingStatus;
use App\Models\ErasureRequest;
use App\Models\Finding;
use App\Models\User;
use App\Services\Web\UrlNormalizer;

it('[J3.4] refuse de créer une demande sans usager ni mandat via /api/findings/requests en mode structure', function () {
    config(['app.mode' => 'structure']);

    $agent = User::factory()->create();
    $org = organization(['domain' => 'annuaire.exemple.test']);

    // Résultat confirmé dont le scan d'origine est absent (ex. purgé après 12 mois) ou sans bénéficiaire.
    $url = 'https://annuaire.exemple.test/fiche/42';
    $finding = new Finding([
        'source' => FindingSource::WebSearch,
        'url' => $url,
        'url_hash' => app(UrlNormalizer::class)->hash($url),
        'domain' => 'annuaire.exemple.test',
        'organization_id' => $org->id,
        'title' => 'Fiche',
        'snippet' => 'Camille Martin',
        'matched' => [DataType::Name],
        'confidence' => 80,
        'first_seen_at' => now(),
        'last_seen_at' => now(),
    ]);
    $finding->user_id = $agent->id;
    $finding->status = FindingStatus::Confirmed;
    $finding->save();

    $response = $this->actingAs($agent)->postJson('/api/findings/requests', [
        'finding_ids' => [$finding->id],
    ]);

    expect($response->status())->toBeIn([200, 409, 422])
        ->and($response->json('created') ?? [])->toBe([])
        ->and(ErasureRequest::count())->toBe(0);
});
