<?php

namespace App\Console\Commands;

use Database\Seeders\DemoSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Remet le compte de démo dans son état de départ (voir DemoSeeder). Planifiée quand APP_DEMO=true :
 * toutes les heures par le planificateur de Laravel, et chaque nuit par une tâche cron sur alwaysdata.
 */
#[Signature('demo:reset {--force : Exécuter même hors mode démo (développement)}')]
#[Description('Réinitialise le compte et les données de démonstration')]
class ResetDemoCommand extends Command
{
    public function handle(): int
    {
        if (! config('app.demo') && ! $this->option('force')) {
            $this->error('Mode démo désactivé (APP_DEMO=false). Utilisez --force en développement.');

            return self::FAILURE;
        }

        $this->laravel->make(DemoSeeder::class)->setContainer($this->laravel)->setCommand($this)->__invoke();

        $this->info('Démo réinitialisée : '.config('app.demo_email'));

        return self::SUCCESS;
    }
}
