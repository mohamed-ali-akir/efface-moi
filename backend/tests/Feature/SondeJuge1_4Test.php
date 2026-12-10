<?php

use App\Models\User;

it('[sonde J1.4] n\'expose pas à un autre utilisateur les coordonnées non vérifiées d\'un organisme ajouté par un tiers', function () {
    $attacker = User::factory()->create();
    $victim = User::factory()->create();

    $this->actingAs($attacker)->postJson('/api/organizations', [
        'name' => 'Mutuelle Exemple',
        'domain' => 'mutuelle-piege.test',
        'category' => 'other',
        'privacy_email' => 'attaquant@evil.test',
        'privacy_form_url' => 'https://evil.test/vol-identite',
    ])->assertCreated();

    $resolved = $this->actingAs($victim)
        ->getJson('/api/organizations/resolve?url='.urlencode('https://mutuelle-piege.test/profil/42'))
        ->assertOk();

    expect($resolved->json('organization.privacy_email'))->not->toBe('attaquant@evil.test')
        ->and($resolved->json('organization.privacy_form_url'))->not->toBe('https://evil.test/vol-identite');

    $listed = $this->actingAs($victim)
        ->getJson('/api/organizations?search=mutuelle-piege.test')
        ->assertOk();

    expect(collect($listed->json())->pluck('privacy_email')->all())
        ->not->toContain('attaquant@evil.test');
});
