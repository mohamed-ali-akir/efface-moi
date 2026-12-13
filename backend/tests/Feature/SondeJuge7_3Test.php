<?php

use App\Models\SecurityEvent;
use App\Services\SecurityLog;

it('applique le limiteur guest-forms par gabarit de route sur /api/invitations/{token} même lorsque le jeton varie', function () {
    config(['app.mode' => 'structure']);

    for ($i = 1; $i <= 6; $i++) {
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.42'])
            ->getJson("/api/invitations/sonde3-jeton-invalide-{$i}")
            ->assertNotFound();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.42'])
        ->getJson('/api/invitations/sonde3-jeton-invalide-7')
        ->assertTooManyRequests();

    expect(SecurityEvent::where('type', SecurityLog::THROTTLED)->exists())->toBeTrue();
});
