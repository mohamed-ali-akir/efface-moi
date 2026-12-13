<?php

namespace App\Notifications;

use App\Console\Commands\CheckDeadlinesCommand;
use App\Enums\EventType;
use App\Models\ErasureRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Courrier envoyé sans date de réception : le délai légal ne peut pas être suivi tant qu'elle manque.
 */
class ReceptionDateMissing extends Notification implements ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public ErasureRequest $erasureRequest)
    {
        // E-mail : file « mail », traitée sans attendre les scans.
        $this->onQueue('mail');
    }

    /** Tous les essais ont échoué (SMTP en panne…) : l'agent n'a pas été prévenu, l'historique de la demande le dit. */
    public function failed(\Throwable $e): void
    {
        $this->erasureRequest->recordEvent(EventType::AlertFailed, ['alert' => 'reception_date_missing', 'error' => class_basename($e)]);
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $request = $this->erasureRequest;

        return (new MailMessage)
            ->subject('Date de réception à saisir : courrier à '.$request->organization->name)
            ->line('Votre courrier à '.$request->organization->name.' est parti il y a plus de '
                .CheckDeadlinesCommand::RECEPTION_REMINDER_DAYS.' jours.')
            ->line('Le délai d\'un mois accordé à l\'organisme court à compter de la réception. Saisissez la date de '
                .'l\'accusé de réception pour que l\'application suive ce délai.')
            ->action('Saisir la date de réception', url('/requests/'.$request->id));
    }
}
