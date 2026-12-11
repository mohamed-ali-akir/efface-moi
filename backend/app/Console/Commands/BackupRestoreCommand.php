<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Restaure une sauvegarde (la plus récente par défaut) : REMPLACE tout le contenu de la base et des mandats.
 * Exige la même APP_KEY et le même schéma (migrations) que l'instance qui a sauvegardé.
 */
#[Signature('backup:restore {file? : chemin d\'une sauvegarde (par défaut la plus récente du dossier des sauvegardes)} {--force : sans confirmation}')]
#[Description('Restaure une sauvegarde chiffrée (remplace la base et les mandats)')]
class BackupRestoreCommand extends Command
{
    public function handle(BackupService $backups): int
    {
        $file = $this->argument('file');
        if (is_string($file) && $file !== '') {
            if (! is_file($file)) {
                $this->error("Fichier introuvable : {$file}");

                return self::FAILURE;
            }
            $content = (string) file_get_contents($file);
            $name = $file;
        } else {
            $disk = Storage::disk('local');
            $name = collect($disk->files((string) config('backup.directory')))
                ->filter(fn (string $f) => str_ends_with($f, '.backup'))->sort()->last();
            if ($name === null) {
                $this->error('Aucune sauvegarde dans le dossier des sauvegardes.');

                return self::FAILURE;
            }
            $content = (string) $disk->get($name);
        }

        if (! $this->option('force') && ! $this->confirm("Remplacer TOUTES les données de l'instance par la sauvegarde {$name} ?")) {
            $this->info('Restauration annulée.');

            return self::FAILURE;
        }

        try {
            $result = $backups->restore($content);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Restauré depuis {$name} : {$result['tables']} tables, {$result['rows']} lignes, {$result['files']} fichiers de mandat.");

        return self::SUCCESS;
    }
}
