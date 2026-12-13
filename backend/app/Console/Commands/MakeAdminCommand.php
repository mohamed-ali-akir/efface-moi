<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\SecurityLog;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Installation d'une instance structure : donne le rôle admin au premier compte (créé en mode particulier,
 * ou déjà existant). Ensuite, les admins invitent l'équipe depuis l'application.
 */
#[Signature('team:admin {email : adresse du compte à promouvoir}')]
#[Description('Donne le rôle administrateur à un compte existant et le réactive')]
class MakeAdminCommand extends Command
{
    public function handle(): int
    {
        $user = User::where('email', (string) $this->argument('email'))->first();
        if ($user === null) {
            $this->error('Aucun compte pour cette adresse.');

            return self::FAILURE;
        }
        if ($user->anonymized_at !== null) {
            $this->error("Compte n°{$user->id} anonymisé : il ne peut plus être réactivé.");

            return self::FAILURE;
        }

        $wasDeactivated = ! $user->isActive();
        $user->forceFill(['role' => UserRole::Admin, 'deactivated_at' => null])->save();
        // Même journal que les changements faits dans l'interface (TeamController), sans auteur : la console.
        app(SecurityLog::class)->record(SecurityLog::ROLE_CHANGED, null, $user, ['role' => UserRole::Admin->value, 'source' => 'console']);
        if ($wasDeactivated) {
            app(SecurityLog::class)->record(SecurityLog::USER_REACTIVATED, null, $user, ['source' => 'console']);
        }
        // Pas d'adresse dans la sortie (elle peut finir dans des journaux).
        $this->info("Compte n°{$user->id} : administrateur actif.");

        return self::SUCCESS;
    }
}
