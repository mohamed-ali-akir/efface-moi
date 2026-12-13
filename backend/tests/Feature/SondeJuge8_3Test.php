<?php

use App\Models\Beneficiary;
use App\Models\ErasureRequest;
use App\Models\User;

it('n\'expose pas les données personnelles des usagers via /api/me/export à un agent dont l\'e-mail n\'est pas vérifié en mode structure', function () {
    config(['app.mode' => 'structure']);

    $agent = User::factory()->unverified()->create();
    $beneficiary = Beneficiary::factory()->for($agent)->create([
        'first_name' => 'Nadia',
        'last_name' => 'Benali',
    ]);
    ErasureRequest::factory()->for($agent)->manual()->create([
        'beneficiary_id' => $beneficiary->id,
        'url' => 'https://annuaire.exemple.test/nadia-benali',
        'body' => 'Lettre au nom de Nadia Benali, 3 rue des Lilas, 71100 Chalon-sur-Saône',
    ]);

    // L'agent non vérifié n'a accès ni aux dossiers d'usagers ni aux demandes.
    $this->actingAs($agent)->getJson("/api/beneficiaries/{$beneficiary->id}/export")->assertForbidden();
    $this->actingAs($agent)->getJson('/api/requests')->assertForbidden();

    // /api/me/export ne doit pas contourner ce refus ni fuiter les données personnelles de l'usager.
    $response = $this->actingAs($agent)->get('/api/me/export');
    if ($response->status() === 200) {
        expect($response->getContent())
            ->not->toContain('Nadia Benali')
            ->not->toContain('3 rue des Lilas')
            ->not->toContain('nadia-benali');
    } else {
        expect($response->status())->toBe(403);
    }
});
