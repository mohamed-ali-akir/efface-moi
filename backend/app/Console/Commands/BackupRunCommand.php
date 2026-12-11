<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Sauvegarde chiffrée de la base et des mandats dans storage/app/private/backups, puis rotation : seules les
 * BACKUP_KEEP plus récentes sont gardées. Lancée chaque nuit par le planificateur.
 */
#[Signature('backup:run')]
#[Description('Sauvegarde chiffrée de la base et des mandats, avec rotation des anciennes')]
class BackupRunCommand extends Command
{
    public function handle(BackupService $backups): int
    {
        try {
            $content = $backups->dump();
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $disk = Storage::disk('local');
        $directory = (string) config('backup.directory');
        $path = $directory.'/'.BackupService::fileName();
        $disk->put($path, $content);
        $this->info("Sauvegarde écrite : {$path} (".number_format(strlen($content) / 1024, 1, ',', ' ').' Ko).');

        $all = collect($disk->files($directory))->filter(fn (string $f) => str_ends_with($f, '.backup'))->sort()->values();
        $old = $all->slice(0, max(0, $all->count() - max(1, (int) config('backup.keep'))));
        $disk->delete($old->all());
        if ($old->isNotEmpty()) {
            $this->info($old->count().' ancienne(s) sauvegarde(s) supprimée(s) (BACKUP_KEEP='.config('backup.keep').').');
        }

        $this->warn('Rappel : APP_KEY et BACKUP_KEY ne sont pas dans la sauvegarde. Gardez-en une copie hors du serveur : '
            .'sans BACKUP_KEY la sauvegarde est illisible, sans APP_KEY les données chiffrées le sont.');

        return self::SUCCESS;
    }
}
