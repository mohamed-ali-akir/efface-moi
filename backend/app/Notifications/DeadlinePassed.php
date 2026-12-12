<?php

namespace App\Notifications;

use App\Enums\EventType;
use App\Models\ErasureRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * E-mail envoyé à l'utilisateur (via le SMTP de l'app, pas via son Gmail)
 * quand le délai légal de réponse est dépassé.
 */
class DeadlinePassed extends Notification implements ShouldQueue
{
    use Queueable;

    /** Demande, scan ou compte supprimé avant le passage du worker : le job est abandonné sans erreur. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(public ErasureRequest $erasureRequest)
    {
        // E-mail : file « mail », traitée sans attendre les scans.
        $this->onQueue('mail');
    }

    /**
     * Tous les essais ont échoué (SMTP en panne…) : la demande est bien « délai dépassé », mais l'agent n'a pas été
     * prévenu. On l'écrit dans l'historique de la demande (visible sur son tableau de bord et dans la demande).
     */
    public function failed(\Throwable $e): void
    {
        $this->erasureRequest->recordEvent(EventType::AlertFailed, ['alert' => 'deadline_passed', 'error' => class_basename($e)]);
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
            ->subject('Délai dépassé : '.$request->organization->name.' n\'a pas répondu')
            ->line('Le délai légal de réponse à votre demande auprès de '.$request->organization->name.' est dépassé.')
            ->line('Vous pouvez envoyer une relance, puis, sans réponse, préparer une plainte auprès de la CNIL.')
            ->action('Voir la demande', url('/requests/'.$request->id));
    }
}
