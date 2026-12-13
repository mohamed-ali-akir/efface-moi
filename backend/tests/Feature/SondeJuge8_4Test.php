<?php

use App\Models\Beneficiary;
use App\Models\ErasureRequest;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Services\SecurityLog;

it('journalise l\'export CSV d\'activité de la structure dans le journal de sécurité', function () {
    config(['app.mode' => 'structure']);

    $admin = User::factory()->admin()->create(['email_verified_at' => now()]);
    $agent = User::factory()->create(['email_verified_at' => now()]);
    $beneficiary = Beneficiary::factory()->for($agent)->create();
    ErasureRequest::factory()->for($agent)->manual()->create(['beneficiary_id' => $beneficiary->id]);

    $response = $this->actingAs($admin)
        ->get('/api/admin/dashboard/activity.csv')
        ->assertOk();
    $response->streamedContent();

    expect(
        SecurityEvent::where('type', SecurityLog::EXPORTED)
            ->where('user_id', $admin->id)
            ->exists(),
    )->toBeTrue('Tout export de données (y compris activity.csv) doit être journalisé dans security_events.');
});
