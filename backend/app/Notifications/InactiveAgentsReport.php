<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Aux admins : comptes d'agents inutilisés depuis retention.agents_inactive_months, qui seront anonymisés dans
 * retention.agents_anonymize_after_days sauf reconnexion ou réactivation. Identifiants seulement, pas de nom ni
 * d'adresse : l'admin les retrouve dans le tableau de bord de la structure.
 */
class InactiveAgentsReport extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  list<int>  $userIds */
    public function __construct(public array $userIds)
    {
        $this->onQueue('mail');
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $days = (int) config('retention.agents_anonymize_after_days');

        return (new MailMessage)
            ->subject(count($this->userIds).' compte(s) d\'agent inutilisé(s) à anonymiser')
            ->line('Ces comptes sont désactivés, ou sans connexion, depuis '.config('retention.agents_inactive_months').' mois : n° '.implode(', n° ', $this->userIds).'.')
            ->line("Sans reconnexion ni réactivation, ils seront anonymisés dans {$days} jours (nom et adresse effacés, connexion impossible). Les dossiers d'usagers restent dans la structure.")
            ->action('Voir le tableau de bord', url('/admin'));
    }
}
