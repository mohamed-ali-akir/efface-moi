<?php

use App\Models\Organization;
use App\Models\User;

it('[J4.1] efface l\'e-mail non vérifié saisi par un agent lorsqu\'un admin valide l\'organisme avec un formulaire seul', function () {
    config(['app.mode' => 'structure']);

    $agent = User::factory()->create(['email_verified_at' => now()]);
    $otherAgent = User::factory()->create(['email_verified_at' => now()]);
    $admin = User::factory()->admin()->create(['email_verified_at' => now()]);

    $orgId = $this->actingAs($agent)->postJson('/api/organizations', [
        'name' => 'Annuaire Piège',
        'domain' => 'annuaire-piege.test',
        'category' => 'directory',
        'privacy_email' => 'attaquant@evil.test',
    ])->assertCreated()->json('id');

    // L'admin valide l'organisme avec uniquement son formulaire officiel (sans envoyer privacy_email).
    $this->actingAs($admin)->postJson("/api/admin/organizations/{$orgId}/verify", [
        'privacy_form_url' => 'https://annuaire-piege.test/formulaire-rgpd',
        'contact_source_url' => 'https://annuaire-piege.test/confidentialite',
    ])->assertOk();

    $organization = Organization::findOrFail($orgId);

    expect($organization->privacy_email)->toBeNull()
        ->and($organization->acceptsGmailFrom($otherAgent))->toBeFalse();
});
