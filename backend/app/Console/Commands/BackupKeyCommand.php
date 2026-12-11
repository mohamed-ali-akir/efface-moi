<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Affiche une nouvelle clé de sauvegarde, à mettre dans BACKUP_KEY et à garder aussi hors du serveur.
 * Rien n'est écrit : changer la clé rendrait illisibles les sauvegardes déjà faites.
 */
#[Signature('backup:key')]
#[Description('Génère une clé BACKUP_KEY (affichée, jamais écrite)')]
class BackupKeyCommand extends Command
{
    public function handle(): int
    {
        $this->line('BACKUP_KEY=base64:'.base64_encode(random_bytes(32)));
        $this->warn('À copier dans le .env ET dans un coffre hors du serveur : sans elle, aucune sauvegarde ne se relit.');

        return self::SUCCESS;
    }
}
