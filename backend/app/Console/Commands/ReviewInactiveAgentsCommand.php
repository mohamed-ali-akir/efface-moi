<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\Invitation;
use App\Models\User;
use App\Notifications\InactiveAgentsReport;
use App\Services\Mail\GoogleTokenRevoker;
use App\Services\SecurityLog;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Exécutée chaque jour (routes/console.php). Un compte d'agent désactivé, ou sans connexion, depuis
 * retention.agents_inactive_months est signalé aux admins ; s'il est toujours inutilisé
 * retention.agents_anonymize_after_days plus tard, il est anonymisé. Une connexion ou une réactivation entre-temps
 * annule le signalement (AuthController::login, TeamController::reactivate).
 */
#[Signature('agents:review-inactive')]
#[Description('Signale aux admins les comptes inutilisés, puis les anonymise')]
class ReviewInactiveAgentsCommand extends Command
{
    public function handle(GoogleTokenRevoker $revoker): int
    {
        // Comptes d'agents : mode structure seulement (en mode particulier, chacun gère son propre compte).
        if (config('app.mode') !== 'structure') {
            $this->info('Mode particulier : aucun compte examiné.');

            return self::SUCCESS;
        }

        // Jamais d'anonymisation sans signalement préalable : sans admin à prévenir, on ne signale personne.
        $admins = User::query()->operationalAdmins()->get();
        if ($admins->isEmpty()) {
            $this->warn('Aucun administrateur actif à prévenir : aucun compte signalé ni anonymisé.');

            return self::SUCCESS;
        }

        $cutoff = now()->subMonths((int) config('retention.agents_inactive_months'));

        $flagged = $this->inactive($cutoff)->whereNull('inactivity_notified_at')->orderBy('id')->pluck('id')->all();
        if ($flagged !== []) {
            User::whereIn('id', $flagged)->update(['inactivity_notified_at' => now()]);
            Notification::send($admins, new InactiveAgentsReport($flagged));
        }

        $due = now()->subDays((int) config('retention.agents_anonymize_after_days'));
        $anonymized = 0;
        $this->inactive($cutoff)->where('inactivity_notified_at', '<=', $due)->lazyById()
            ->each(function (User $user) use (&$anonymized, $revoker) {
                $this->anonymize($user, $revoker);
                $anonymized++;
            });

        // Identifiants seulement dans la sortie (elle finit dans les logs du cron).
        $this->info(count($flagged).' compte(s) signalé(s), '.$anonymized.' anonymisé(s).');

        return self::SUCCESS;
    }

    /**
     * Comptes non anonymisés désactivés avant $cutoff (agents comme admins), ou agents actifs sans connexion depuis
     * $cutoff. Un admin actif n'est jamais anonymisé d'office : l'instance ne doit pas perdre ses administrateurs.
     *
     * @return Builder<User>
     */
    private function inactive(\DateTimeInterface $cutoff): Builder
    {
        return User::query()
            ->whereNull('anonymized_at')
            ->where(fn (Builder $q) => $q
                ->where('deactivated_at', '<', $cutoff)
                ->orWhere(fn (Builder $q) => $q
                    ->where('role', UserRole::Agent)
                    ->whereNull('deactivated_at')
                    ->where(fn (Builder $q) => $q
                        ->where('last_login_at', '<', $cutoff)
                        ->orWhere(fn (Builder $q) => $q->whereNull('last_login_at')->where('created_at', '<', $cutoff))
                    )
                )
            );
    }

    /**
     * Nom, adresse et mot de passe remplacés, profil, accès Gmail (révoqué chez Google), sessions, jetons de
     * réinitialisation et invitations à son adresse supprimés, compte désactivé. Les dossiers d'usagers et les
     * demandes restent : ils appartiennent au suivi de la structure, et un admin peut les gérer (BeneficiaryPolicy).
     */
    private function anonymize(User $user, GoogleTokenRevoker $revoker): void
    {
        // D'abord révoquer chez Google, tant qu'on a encore le jeton.
        if ($user->googleAccount !== null) {
            $revoker->revoke($user->googleAccount);
        }

        DB::transaction(function () use ($user) {
            $user->profile()->delete();
            $user->googleAccount()->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            // Tables sans clé étrangère vers users : l'adresse y resterait.
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            // Adresse chiffrée en base : comparaison après déchiffrement.
            $email = mb_strtolower($user->email);
            Invitation::query()->lazyById()
                ->filter(fn (Invitation $i) => mb_strtolower($i->email) === $email)
                ->each(fn (Invitation $i) => $i->delete());
            $user->forceFill([
                'name' => 'Agent anonymisé n° '.$user->id,
                'email' => 'anonyme-'.$user->id.'@invalid.invalid',
                'password' => Hash::make(Str::random(64)),
                'remember_token' => null,
                'deactivated_at' => $user->deactivated_at ?? now(),
                'anonymized_at' => now(),
            ])->save();
            // Action du système (pas d'auteur) : identifiant seulement, jamais l'ancienne adresse.
            app(SecurityLog::class)->record(SecurityLog::USER_ANONYMIZED, null, $user);
        });
    }
}
