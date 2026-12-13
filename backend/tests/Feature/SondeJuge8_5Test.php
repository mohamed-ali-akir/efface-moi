<?php

use App\Enums\UserRole;
use App\Models\User;
use App\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;

it('refuse de réactiver ou promouvoir un compte anonymisé via structure:install même sans autre admin actif', function () {
    Notification::fake();

    $anonymized = User::factory()->create([
        'name' => 'Agent anonymisé n° 99',
        'email' => 'anonyme-99@invalid.invalid',
        'email_verified_at' => now(),
        'deactivated_at' => now()->subYear(),
        'anonymized_at' => now()->subDays(5),
    ]);

    $envFile = tempnam(sys_get_temp_dir(), 'env-sonde5-');
    $initialEnv = "APP_MODE=structure\n";
    file_put_contents($envFile, $initialEnv);

    try {
        $this->artisan('structure:install', [
            '--name' => 'Asso Exemple',
            '--address' => '3 rue des Lilas, 71100 Chalon-sur-Saône',
            '--contact' => 'contact@asso-exemple.test',
            '--dpo' => 'dpo@asso-exemple.test',
            '--hosting-name' => 'Hébergeur Exemple SAS',
            '--hosting-address' => '1 rue des Serveurs, 75000 Paris',
            '--admin-name' => 'Ancien Agent',
            '--admin-email' => 'anonyme-99@invalid.invalid',
            '--smtp-host' => 'smtp.asso-exemple.test',
            '--smtp-port' => '587',
            '--smtp-username' => 'envoi@asso-exemple.test',
            '--smtp-password' => 'secret-smtp-123',
            '--from' => 'envoi@asso-exemple.test',
            '--env-file' => $envFile,
            '--no-interaction' => true,
        ])->assertFailed();

        $fresh = $anonymized->fresh();
        expect($fresh->isActive())->toBeFalse()
            ->and($fresh->role)->toBe(UserRole::Agent)
            ->and((string) file_get_contents($envFile))->toBe($initialEnv);
        Notification::assertNotSentTo($anonymized, ResetPassword::class);
    } finally {
        @unlink($envFile);
    }
});
