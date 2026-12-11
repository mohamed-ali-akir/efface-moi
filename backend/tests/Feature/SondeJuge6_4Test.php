<?php

use App\Services\Backup\BackupService;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Storage;

it('refuse dans backup:restore tout fichier de l\'archive situé hors des dossiers configurés (mandates/)', function () {
    Storage::fake('local');
    $rawKey = str_repeat('b', 32);
    config(['backup.key' => 'base64:'.base64_encode($rawKey)]);

    Storage::disk('local')->put('backups/autre-sauvegarde.backup', 'CONTENU-INTACT');

    $encrypted = app(BackupService::class)->dump();
    $encrypter = new Encrypter($rawKey, 'aes-256-gcm');

    /** @var array{files: array<string, string>} $payload */
    $payload = json_decode((string) gzdecode($encrypter->decryptString($encrypted)), true, flags: JSON_THROW_ON_ERROR);
    $payload['files']['backups/autre-sauvegarde.backup'] = base64_encode('ECRASE-PAR-RESTORE');
    $payload['files']['hors-mandats/intrus.txt'] = base64_encode('INTRUS');

    $tampered = $encrypter->encryptString((string) gzencode(json_encode($payload, JSON_THROW_ON_ERROR), 9));

    $rejected = false;
    try {
        app(BackupService::class)->restore($tampered);
    } catch (RuntimeException|InvalidArgumentException) {
        $rejected = true;
    }

    expect($rejected)->toBeTrue('restore() doit rejeter tout chemin hors de config(\'backup.file_directories\').')
        ->and(Storage::disk('local')->get('backups/autre-sauvegarde.backup'))->toBe('CONTENU-INTACT')
        ->and(Storage::disk('local')->exists('hors-mandats/intrus.txt'))->toBeFalse();
});
