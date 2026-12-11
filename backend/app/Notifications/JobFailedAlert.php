<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Alerte aux admins : un job a épuisé ses essais. Seuls le nom du job, la file et le type d'erreur sont
 * donnés (jamais le contenu du job, qui peut contenir des données personnelles).
 */
class JobFailedAlert extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $job, public string $failedQueue, public string $error)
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
        return (new MailMessage)
            ->subject("Supervision : le job {$this->job} a échoué")
            ->line("Le job {$this->job} (file « {$this->failedQueue} ») a échoué définitivement : {$this->error}.")
            ->line('Détail dans la table failed_jobs et le journal du serveur ; « php artisan queue:retry all » le relance.')
            ->line('Les échecs suivants du même job ne sont pas signalés pendant une heure.');
    }
}
