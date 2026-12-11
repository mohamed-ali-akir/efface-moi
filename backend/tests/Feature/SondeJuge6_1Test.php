<?php

use App\Models\User;
use App\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;

it('refuse de réactiver un administrateur désactivé via structure:install lorsqu\'un administrateur actif existe déjà', function () {
    Notification::fake();

    User::factory()->admin()->create([
        'email' => 'admin.actif@asso-exemple.test',
        'email_verified_at' => now(),
    ]);
    $revokedAdmin = User::factory()->admin()->create([
        'email' => 'ancien.admin@asso-exemple.test',
        'email_verified_at' => now(),
        'deactivated_at' => now()->subDays(10),
    ]);

    $envFile = tempnam(sys_get_temp_dir(), 'env-sonde1-');
    $initialEnv = "APP_MODE=structure\nSTRUCTURE_NAME=\"Ancienne Asso\"\n";
    file_put_contents($envFile, $initialEnv);

    try {
        $this->artisan('structure:install', [
            '--name' => 'Asso Exemple',
            '--address' => '3 rue des Lilas, 71100 Chalon-sur-Saône',
            '--contact' => 'contact@asso-exemple.test',
            '--dpo' => 'dpo@asso-exemple.test',
            '--admin-name' => 'Ancien Admin',
            '--admin-email' => 'ancien.admin@asso-exemple.test',
            '--smtp-host' => 'smtp.asso-exemple.test',
            '--smtp-port' => '587',
            '--smtp-username' => 'envoi@asso-exemple.test',
            '--smtp-password' => 'secret-smtp-123',
            '--from' => 'envoi@asso-exemple.test',
            '--env-file' => $envFile,
            '--no-interaction' => true,
        ])->assertFailed();

        expect($revokedAdmin->fresh()->isActive())->toBeFalse()
            ->and((string) file_get_contents($envFile))->toBe($initialEnv);
        Notification::assertNotSentTo($revokedAdmin, ResetPassword::class);
    } finally {
        @unlink($envFile);
    }
});
