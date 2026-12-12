<?php

namespace App\Console\Commands;

use App\Services\LetterGenerator;
use App\Services\Letters\Letter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Régénère le banc de lettres de référence (tests/Fixtures/lettres) depuis son catalogue de cas.
 * À lancer après une modification voulue d'un modèle de lettre, puis relire le diff avant de commiter.
 */
#[Signature('letters:golden')]
#[Description('Régénère les lettres de référence de tests/Fixtures/lettres')]
class LettersGoldenCommand extends Command
{
    public function handle(LetterGenerator $generator): int
    {
        $dir = self::directory();
        if (! is_file($dir.'/cas.php')) {
            $this->error('Catalogue introuvable : '.$dir.'/cas.php (dossier tests absent ?)');

            return self::FAILURE;
        }

        $written = [];
        foreach (self::cases() as $name => $make) {
            file_put_contents($dir.'/'.$name.'.txt', self::render($make($generator)));
            $written[] = $name.'.txt';
        }

        // Un cas retiré du catalogue ne laisse pas de fichier orphelin.
        foreach (glob($dir.'/*.txt') ?: [] as $file) {
            if (! in_array(basename($file), $written, true)) {
                unlink($file);
            }
        }

        $this->info(count($written).' lettre(s) de référence écrite(s) dans tests/Fixtures/lettres.');

        return self::SUCCESS;
    }

    public static function directory(): string
    {
        // Sans base_path() : le jeu de données de LetterGoldenTest est lu avant le démarrage de l'application.
        return dirname(__DIR__, 3).'/tests/Fixtures/lettres';
    }

    /** @return array<string, \Closure(LetterGenerator): Letter> */
    public static function cases(): array
    {
        return require self::directory().'/cas.php';
    }

    /** Texte rangé dans le fichier : objet, ligne vide, corps ; fins de ligne Unix. */
    public static function render(Letter $letter): string
    {
        return str_replace("\r\n", "\n", 'Objet : '.$letter->subject."\n\n".rtrim($letter->body)."\n");
    }
}
