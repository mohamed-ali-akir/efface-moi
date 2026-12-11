<?php

namespace App\Console\Commands;

use App\Support\ConfigValidator;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Contrôle d'une instance installée : configuration complète (mêmes règles qu'au démarrage en production),
 * puis envoi réel d'un e-mail de test par le transport configuré, à l'adresse de contact de la structure.
 */
#[Signature('structure:check {--to= : destinataire de l\'e-mail de test (par défaut STRUCTURE_CONTACT_EMAIL)}')]
#[Description('Vérifie la configuration de l\'instance et envoie un e-mail de test')]
class StructureCheckCommand extends Command
{
    public function handle(): int
    {
        $problems = ConfigValidator::problems();
        foreach ($problems as $problem) {
            $this->error('✗ '.$problem);
        }
        if ($problems !== []) {
            return self::FAILURE;
        }
        $this->info('✓ Configuration complète.');

        $to = (string) ($this->option('to') ?: config('structure.contact_email'));
        try {
            Mail::raw(
                'E-mail de test envoyé par « php artisan structure:check » depuis '.config('app.url').".\n"
                .'Si vous le recevez, les lettres de l\'instance partiront par ce serveur SMTP.',
                fn (Message $message) => $message->to($to)->subject('efface-moi : e-mail de test de '.config('structure.name')),
            );
        } catch (Throwable $e) {
            $this->error('✗ Envoi de l\'e-mail de test impossible ('.class_basename($e).') : vérifiez MAIL_HOST, MAIL_PORT, '
                .'MAIL_USERNAME, MAIL_PASSWORD et que MAIL_FROM_ADDRESS est autorisée par ce serveur.');

            return self::FAILURE;
        }
        $this->info('✓ E-mail de test remis au serveur SMTP ('.config('mail.default').') : vérifiez sa réception.');

        return self::SUCCESS;
    }
}
