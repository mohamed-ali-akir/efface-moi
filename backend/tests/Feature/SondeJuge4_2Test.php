<?php

use App\Models\User;

it('[J4.2] montre à l\'administrateur les coordonnées en attente de modération saisies par un agent', function () {
    config(['app.mode' => 'structure']);

    $agent = User::factory()->create(['email_verified_at' => now()]);
    $admin = User::factory()->admin()->create(['email_verified_at' => now()]);

    $orgId = $this->actingAs($agent)->postJson('/api/organizations', [
        'name' => 'Organisme En Attente',
        'domain' => 'organisme-attente.test',
        'category' => 'directory',
        'privacy_email' => 'dpo@organisme-attente.test',
        'privacy_form_url' => 'https://organisme-attente.test/rgpd',
        'dpo_name' => 'Claire DPO',
    ])->assertCreated()->json('id');

    $response = $this->actingAs($admin)
        ->getJson('/api/admin/organizations?status=pending')
        ->assertOk();

    $pending = collect($response->json())->firstWhere('id', $orgId);

    expect($pending)->not->toBeNull()
        ->and($pending['privacy_email'])->toBe('dpo@organisme-attente.test')
        ->and($pending['privacy_form_url'])->toBe('https://organisme-attente.test/rgpd')
        ->and($pending['dpo_name'])->toBe('Claire DPO')
        ->and($pending['contacts_hidden'])->toBeFalse();
});
