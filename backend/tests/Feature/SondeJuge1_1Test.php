<?php

use App\Enums\Channel;
use App\Enums\LegalGround;
use App\Models\ErasureRequest;
use App\Models\Organization;
use App\Models\User;

it('[sonde J1.1] empêche de conserver un retrait du consentement ou une opposition après changement de base légale par PATCH sans legal_grounds', function () {
    $user = User::factory()->create();
    $org = Organization::factory()->create();

    $consentId = $this->actingAs($user)->postJson('/api/requests', [
        'url' => 'https://annuaire.exemple.test/camille-1',
        'organization_id' => $org->id,
        'data_types' => ['name'],
        'channel' => Channel::Manual->value,
        'processing_basis' => 'consent',
        'own_data_confirmed' => true,
    ])->assertCreated()->json('id');

    $response = $this->actingAs($user)->patchJson("/api/requests/{$consentId}", [
        'processing_basis' => 'contract',
        'regenerate_letter' => true,
    ]);

    $consentRequest = ErasureRequest::findOrFail($consentId);
    if ($response->status() !== 422) {
        $response->assertOk();
        expect($consentRequest->legal_grounds->all())->not->toContain(LegalGround::ConsentWithdrawn)
            ->and($consentRequest->body)->not->toContain('je retire le consentement');
    } else {
        expect($response->status())->toBe(422);
    }

    $objectionId = $this->actingAs($user)->postJson('/api/requests', [
        'url' => 'https://annuaire.exemple.test/camille-2',
        'organization_id' => $org->id,
        'data_types' => ['name'],
        'channel' => Channel::Manual->value,
        'processing_basis' => 'legitimate_interest',
        'marketing' => true,
        'own_data_confirmed' => true,
    ])->assertCreated()->json('id');

    $response2 = $this->actingAs($user)->patchJson("/api/requests/{$objectionId}", [
        'processing_basis' => 'legal_obligation',
        'marketing' => false,
        'regenerate_letter' => true,
    ]);

    $objectionRequest = ErasureRequest::findOrFail($objectionId);
    if ($response2->status() !== 422) {
        $response2->assertOk();
        expect($objectionRequest->legal_grounds->all())
            ->not->toContain(LegalGround::Objection)
            ->not->toContain(LegalGround::MarketingObjection)
            ->and($objectionRequest->body)->not->toContain('article 21.1')
            ->and($objectionRequest->body)->not->toContain('art. 21.2');
    } else {
        expect($response2->status())->toBe(422);
    }
});
