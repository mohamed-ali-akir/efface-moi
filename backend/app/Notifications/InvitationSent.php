<?php

namespace App\Notifications;

use App\Models\Invitation;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Lien d'invitation envoyé à un futur agent. Pas mis en file : le jeton en clair ne doit pas être
 * écrit dans la table des jobs.
 */
class InvitationSent extends Notification
{
    use Queueable;

    public function __construct(public Invitation $invitation, public string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Invitation à rejoindre '.config('app.name'))
            ->line('Vous êtes invité à rejoindre l\'équipe en tant que '.mb_strtolower($this->invitation->role->label()).'.')
            ->action('Créer mon compte', $this->url)
            ->line('Ce lien ne sert qu\'une fois et expire le '.$this->invitation->expires_at
                ->timezone((string) config('app.display_timezone'))->format('d/m/Y à H:i').'.');
    }
}
