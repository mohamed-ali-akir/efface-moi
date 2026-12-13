<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use App\Support\EnvFile;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Installation d'une instance pour une structure : identité (nom, adresse, contact, DPO), réglages SMTP et
 * premier admin. Les réglages vont dans le .env ; l'admin reçoit un lien pour choisir son mot de passe
 * (aucun mot de passe n'est tapé dans la console ni affiché). Sans option, chaque valeur est demandée.
 */
#[Signature('structure:install
    {--name= : nom de la structure}
    {--address= : adresse postale}
    {--contact= : adresse e-mail de contact des usagers}
    {--dpo= : adresse e-mail du DPO ou du référent RGPD}
    {--hosting-name= : hébergeur du site (raison sociale, pour les mentions légales)}
    {--hosting-address= : adresse de l\'hébergeur}
    {--admin-name= : prénom et nom du premier admin}
    {--admin-email= : adresse e-mail du premier admin}
    {--smtp-host= : serveur SMTP}
    {--smtp-port=587 : port SMTP}
    {--smtp-username= : identifiant SMTP}
    {--smtp-password= : mot de passe SMTP (demandé sans écho s\'il manque)}
    {--from= : adresse d\'envoi des lettres (domaine de la structure)}
    {--env-file= : fichier .env à compléter (par défaut celui de l\'application)}')]
#[Description('Installe l\'instance d\'une structure : identité, SMTP et premier admin')]
class StructureInstallCommand extends Command
{
    public function handle(): int
    {
        $values = [
            'name' => $this->value('name', 'Nom de la structure'),
            'address' => $this->value('address', 'Adresse postale de la structure'),
            'contact' => $this->value('contact', 'Adresse e-mail de contact des usagers'),
            'dpo' => $this->value('dpo', 'Adresse e-mail du DPO ou du référent RGPD'),
            'hosting_name' => $this->value('hosting-name', 'Hébergeur du site (raison sociale)'),
            'hosting_address' => $this->value('hosting-address', 'Adresse de l\'hébergeur'),
            'admin_name' => $this->value('admin-name', 'Prénom et nom du premier admin'),
            'admin_email' => $this->value('admin-email', 'Adresse e-mail du premier admin'),
            'smtp_host' => $this->value('smtp-host', 'Serveur SMTP (ex. smtp-asso.alwaysdata.net)'),
            'smtp_port' => $this->value('smtp-port', 'Port SMTP'),
            'smtp_username' => $this->value('smtp-username', 'Identifiant SMTP'),
            'smtp_password' => $this->value('smtp-password', 'Mot de passe SMTP', secret: true),
            'from' => $this->value('from', 'Adresse d\'envoi des lettres'),
        ];

        $validator = Validator::make($values, [
            'name' => ['required', 'string', 'max:120'],
            'address' => ['required', 'string', 'max:255'],
            'contact' => ['required', 'email'],
            'dpo' => ['required', 'email'],
            'hosting_name' => ['required', 'string', 'max:120'],
            'hosting_address' => ['required', 'string', 'max:255'],
            'admin_name' => ['required', 'string', 'max:120'],
            'admin_email' => ['required', 'email'],
            'smtp_host' => ['required', 'string', 'max:255'],
            'smtp_port' => ['required', 'integer', 'between:1,65535'],
            'smtp_username' => ['required', 'string'],
            'smtp_password' => ['required', 'string'],
            'from' => ['required', 'email'],
        ], [], [
            'name' => '--name', 'address' => '--address', 'contact' => '--contact', 'dpo' => '--dpo',
            'hosting_name' => '--hosting-name', 'hosting_address' => '--hosting-address',
            'admin_name' => '--admin-name', 'admin_email' => '--admin-email', 'smtp_host' => '--smtp-host',
            'smtp_port' => '--smtp-port', 'smtp_username' => '--smtp-username', 'smtp_password' => '--smtp-password', 'from' => '--from',
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $admins = User::query()->where('role', UserRole::Admin)->whereNull('deactivated_at')->count();
        $existing = User::query()->where('email', $values['admin_email'])->first();
        // Un compte anonymisé est définitif, même sans autre admin (comme team:admin et TeamController).
        if ($existing?->anonymized_at !== null) {
            $this->error("Compte n°{$existing->id} anonymisé : il ne peut plus être réactivé. Choisissez une autre adresse.");

            return self::FAILURE;
        }
        // Relancer l'installation ne sert qu'à corriger la configuration : avec un admin actif, seul un admin
        // ACTIF peut être redonné ; un compte désactivé n'est réactivé ici que s'il ne reste aucun admin actif
        // (reprise de l'instance).
        if ($admins > 0 && ($existing === null || $existing->role !== UserRole::Admin || ! $existing->isActive())) {
            $this->error('Cette instance a déjà un admin : les suivants s\'invitent depuis l\'application (Équipe).');

            return self::FAILURE;
        }

        $envPath = (string) ($this->option('env-file') ?: app()->environmentFilePath());
        (new EnvFile($envPath))->set([
            'APP_MODE' => 'structure',
            'STRUCTURE_NAME' => $values['name'],
            'STRUCTURE_ADDRESS' => $values['address'],
            'STRUCTURE_CONTACT_EMAIL' => $values['contact'],
            'STRUCTURE_DPO_EMAIL' => $values['dpo'],
            'STRUCTURE_HOSTING_NAME' => $values['hosting_name'],
            'STRUCTURE_HOSTING_ADDRESS' => $values['hosting_address'],
            'MAIL_SENDER' => 'smtp',
            'MAIL_MAILER' => 'smtp',
            'MAIL_HOST' => $values['smtp_host'],
            'MAIL_PORT' => (string) $values['smtp_port'],
            'MAIL_USERNAME' => $values['smtp_username'],
            'MAIL_PASSWORD' => $values['smtp_password'],
            'MAIL_FROM_ADDRESS' => $values['from'],
            'MAIL_FROM_NAME' => $values['name'],
        ]);
        $this->info("Identité et SMTP écrits dans {$envPath}.");

        $admin = $existing ?? DB::transaction(function () use ($values) {
            [$first, $last] = array_pad(explode(' ', trim($values['admin_name']), 2), 2, '');
            $user = User::create([
                'name' => $values['admin_name'],
                'email' => $values['admin_email'],
                // Mot de passe aléatoire jamais communiqué : l'admin choisit le sien par le lien reçu.
                'password' => Str::password(40),
            ]);
            $user->profile()->create(['first_name' => $first, 'last_name' => $last]);

            return $user;
        });
        // L'adresse est confirmée par l'installateur : le lien reçu prouve qu'elle fonctionne.
        $admin->forceFill(['role' => UserRole::Admin, 'deactivated_at' => null, 'email_verified_at' => $admin->email_verified_at ?? now()])->save();

        $status = Password::sendResetLink(['email' => $admin->email]);
        $this->info("Premier admin : compte n°{$admin->id}. ".($status === Password::RESET_LINK_SENT
            ? 'Un lien pour choisir son mot de passe lui a été envoyé.'
            : 'Envoi du lien impossible pour l\'instant : il utilisera « Mot de passe oublié ».'));
        $this->line('Ensuite : « php artisan config:cache », puis « php artisan structure:check » (envoie un e-mail de test).');

        return self::SUCCESS;
    }

    private function value(string $option, string $question, bool $secret = false): string
    {
        $value = $this->option($option);
        if (is_string($value) && $value !== '') {
            return trim($value);
        }
        if (! $this->input->isInteractive()) {
            return '';
        }

        return trim((string) ($secret ? $this->secret($question) : $this->ask($question)));
    }
}
