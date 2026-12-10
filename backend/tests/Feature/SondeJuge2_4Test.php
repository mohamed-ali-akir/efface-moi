<?php

use App\Enums\Channel;
use App\Models\ErasureRequest;
use App\Models\Organization;
use App\Models\User;

it('[J2.4] ne laisse pas un retrait du consentement ou une opposition art. 21.1 dans la lettre après changement de base légale par PATCH sans regenerate_letter', function () {
    $user = User::factory()->create();
    $org = Organization::factory()->create();

    $consentId = $this->actingAs($user)->postJson('/api/requests', [
        'url' => 'https://annuaire.exemple.test/camille-consent',
        'organization_id' => $org->id,
        'data_types' => ['name'],
        'channel' => Channel::Manual->value,
        'processing_basis' => 'consent',
        'own_data_confirmed' => true,
    ])->assertCreated()->json('id');

    $res1 = $this->actingAs($user)->patchJson("/api/requests/{$consentId}", [
        'processing_basis' => 'contract',
    ]);

    $consentRequest = ErasureRequest::findOrFail($consentId);
    if ($res1->status() !== 422) {
        $res1->assertOk();
        expect($consentRequest->body)->not->toContain('je retire le consentement')
            ->and($consentRequest->body)->not->toContain('art. 17.1.b');
    } else {
        expect($res1->status())->toBe(422);
    }

    $objectionId = $this->actingAs($user)->postJson('/api/requests', [
        'url' => 'https://annuaire.exemple.test/camille-objection',
        'organization_id' => $org->id,
        'data_types' => ['name'],
        'channel' => Channel::Manual->value,
        'processing_basis' => 'legitimate_interest',
        'own_data_confirmed' => true,
    ])->assertCreated()->json('id');

    $res2 = $this->actingAs($user)->patchJson("/api/requests/{$objectionId}", [
        'processing_basis' => 'legal_obligation',
    ]);

    $objectionRequest = ErasureRequest::findOrFail($objectionId);
    if ($res2->status() !== 422) {
        $res2->assertOk();
        expect($objectionRequest->subject)->not->toContain('articles 21')
            ->and($objectionRequest->body)->not->toContain('article 21.1');
    } else {
        expect($res2->status())->toBe(422);
    }
});
