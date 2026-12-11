<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Alerte aux admins : une source du scanner a échoué plusieurs scans de suite (clé expirée, service
 * en panne, quota atteint). Ni identité recherchée ni contenu de scan : la source et le nombre d'échecs.
 */
class ScannerSourceDown extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $source, public int $failures, public string $error)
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
            ->subject("Scanner : la source « {$this->source} » est en échec")
            ->line("La source « {$this->source} » a échoué {$this->failures} scans de suite (dernière erreur : {$this->error}).")
            ->line('Les scans continuent avec les autres sources, mais leurs résultats sont incomplets.')
            ->line('Vérifiez sa configuration (clé, adresse du service, quota) et le journal du serveur.');
    }
}
