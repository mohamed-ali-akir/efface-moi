<?php

namespace App\Support;

use App\Exceptions\InvalidConfigurationException;

/**
 * Vérifie la configuration d'une instance avant de servir : chaque manque donne un message qui dit quelle
 * variable renseigner et pourquoi. Utilisé au démarrage en production (AppServiceProvider) et par
 * « php artisan structure:check ». Ne lit que config() : jamais le fichier .env lui-même.
 */
class ConfigValidator
{
    /**
     * Au démarrage d'une requête web en production : refuse de servir si la configuration est incomplète.
     * Hors production et en console (installation, migrations, structure:check), rien n'est bloqué.
     *
     * @throws InvalidConfigurationException
     */
    public static function guardBoot(bool $production, bool $console): void
    {
        if (! $production || $console) {
            return;
        }
        $problems = self::problems();
        if ($problems !== []) {
            throw new InvalidConfigurationException($problems);
        }
    }

    /**
     * @return list<string> problèmes trouvés (vide = configuration utilisable)
     */
    public static function problems(): array
    {
        $problems = [];

        if (! is_string(config('app.key')) || config('app.key') === '') {
            $problems[] = 'APP_KEY manquante : lancez « php artisan key:generate » (sans elle, rien ne peut être chiffré).';
        }

        $url = (string) config('app.url');
        $host = (string) parse_url($url, PHP_URL_HOST);
        if (! str_starts_with($url, 'https://') || $host === '' || in_array($host, ['localhost', '127.0.0.1', '[::1]'], true)) {
            $problems[] = "APP_URL doit être l'adresse publique du site en https (valeur actuelle : « {$url} ») : les liens des e-mails en dépendent.";
        }

        if (config('app.debug') === true) {
            $problems[] = 'APP_DEBUG doit valoir false : sinon une erreur affiche le code et la configuration aux visiteurs.';
        }

        $mode = config('app.mode');
        if (! in_array($mode, ['particulier', 'structure'], true)) {
            $problems[] = 'APP_MODE doit valoir « structure » ou « particulier » (valeur actuelle : « '.(is_scalar($mode) ? (string) $mode : '?').' »).';
        }

        if (config('app.mode') === 'structure') {
            if (config('app.demo') === true) {
                $problems[] = 'APP_DEMO doit valoir false en mode structure : la démo ouvre un compte partagé sans mot de passe.';
            }

            $identity = [
                'name' => ['STRUCTURE_NAME', 'nom de la structure, cité dans les lettres et les pages légales'],
                'address' => ['STRUCTURE_ADDRESS', 'adresse postale, exigée dans les mentions légales'],
                'contact_email' => ['STRUCTURE_CONTACT_EMAIL', 'adresse de contact des usagers'],
                'dpo_email' => ['STRUCTURE_DPO_EMAIL', 'adresse du délégué à la protection des données ou du référent RGPD'],
                'hosting.name' => ['STRUCTURE_HOSTING_NAME', 'hébergeur du site, exigé dans les mentions légales'],
                'hosting.address' => ['STRUCTURE_HOSTING_ADDRESS', 'adresse de l\'hébergeur, exigée dans les mentions légales'],
            ];
            foreach ($identity as $key => [$variable, $role]) {
                $value = config("structure.{$key}");
                if (! is_string($value) || trim($value) === '') {
                    $problems[] = "{$variable} manquant : {$role}.";
                }
            }
            foreach (['contact_email' => 'STRUCTURE_CONTACT_EMAIL', 'dpo_email' => 'STRUCTURE_DPO_EMAIL'] as $key => $variable) {
                $value = config("structure.{$key}");
                if (is_string($value) && trim($value) !== '' && filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
                    $problems[] = "{$variable} n'est pas une adresse e-mail valide.";
                }
            }

            if (config('services.mail_sender') !== 'smtp') {
                $problems[] = 'MAIL_SENDER doit valoir smtp en mode structure : les lettres partent de l\'adresse de la structure.';
            }
        }

        if (config('services.mail_sender') === 'smtp' || config('app.mode') === 'structure') {
            if (config('mail.default') !== 'smtp') {
                $problems[] = 'MAIL_MAILER doit valoir smtp : les lettres et les e-mails du compte passent par le serveur SMTP.';
            }
            if (! is_string(config('mail.mailers.smtp.host')) || in_array(config('mail.mailers.smtp.host'), ['', '127.0.0.1', 'localhost'], true)) {
                $problems[] = 'MAIL_HOST manquant : adresse du serveur SMTP de la structure (ou de son fournisseur).';
            }
            $from = config('mail.from.address');
            if (! is_string($from) || filter_var($from, FILTER_VALIDATE_EMAIL) === false || str_ends_with($from, '@example.com')) {
                $problems[] = 'MAIL_FROM_ADDRESS manquante : adresse d\'envoi de la structure (domaine dont le SPF et le DKIM autorisent ce serveur).';
            }
        }

        return $problems;
    }
}
