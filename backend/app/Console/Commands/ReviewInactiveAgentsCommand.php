<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use App\Notifications\InactiveAgentsReport;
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
#[Description('Signale aux admins les comptes d\'agents inutilisés, puis les anonymise')]
class ReviewInactiveAgentsCommand extends Command
{
    public function handle(): int
    {
        $cutoff = now()->subMonths((int) config('retention.agents_inactive_months'));

        $flagged = $this->inactive($cutoff)->whereNull('inactivity_notified_at')->orderBy('id')->pluck('id')->all();
        if ($flagged !== []) {
            User::whereIn('id', $flagged)->update(['inactivity_notified_at' => now()]);
            Notification::send(User::query()->operationalAdmins()->get(), new InactiveAgentsReport($flagged));
        }

        $due = now()->subDays((int) config('retention.agents_anonymize_after_days'));
        $anonymized = 0;
        $this->inactive($cutoff)->where('inactivity_notified_at', '<=', $due)->lazyById()
            ->each(function (User $user) use (&$anonymized) {
                $this->anonymize($user);
                $anonymized++;
            });

        // Identifiants seulement dans la sortie (elle finit dans les logs du cron).
        $this->info(count($flagged).' compte(s) signalé(s), '.$anonymized.' anonymisé(s).');

        return self::SUCCESS;
    }

    /**
     * Agents (pas les admins) non anonymisés, désactivés avant $cutoff, ou actifs sans connexion depuis $cutoff.
     *
     * @return Builder<User>
     */
    private function inactive(\DateTimeInterface $cutoff): Builder
    {
        return User::query()
            ->where('role', UserRole::Agent)
            ->whereNull('anonymized_at')
            ->where(fn (Builder $q) => $q
                ->where('deactivated_at', '<', $cutoff)
                ->orWhere(fn (Builder $q) => $q
                    ->whereNull('deactivated_at')
                    ->where(fn (Builder $q) => $q
                        ->where('last_login_at', '<', $cutoff)
                        ->orWhere(fn (Builder $q) => $q->whereNull('last_login_at')->where('created_at', '<', $cutoff))
                    )
                )
            );
    }

    /**
     * Nom, adresse et mot de passe remplacés, profil, accès Gmail et sessions supprimés, compte désactivé.
     * Les dossiers d'usagers et les demandes restent : ils appartiennent au suivi de la structure.
     */
    private function anonymize(User $user): void
    {
        DB::transaction(function () use ($user) {
            $user->profile()->delete();
            $user->googleAccount()->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $user->forceFill([
                'name' => 'Agent anonymisé n° '.$user->id,
                'email' => 'anonyme-'.$user->id.'@invalid.invalid',
                'password' => Hash::make(Str::random(64)),
                'remember_token' => null,
                'deactivated_at' => $user->deactivated_at ?? now(),
                'anonymized_at' => now(),
            ])->save();
        });
    }
}
