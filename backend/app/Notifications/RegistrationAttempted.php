<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Quelqu'un a voulu créer un compte avec une adresse qui en a déjà un. L'inscription répond la même chose que pour
 * une adresse libre (pas d'énumération des comptes, OWASP-F4) : c'est le titulaire qui est prévenu, par e-mail.
 */
class RegistrationAttempted extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct()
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
            ->subject('Tentative d\'inscription avec votre adresse')
            ->line('Quelqu\'un vient de demander la création d\'un compte '.config('app.name').' avec votre adresse e-mail, qui en a déjà un.')
            ->line('Si c\'était vous, connectez-vous simplement, ou utilisez « Mot de passe oublié ».')
            ->line('Sinon, vous n\'avez rien à faire : aucun compte n\'a été créé et votre mot de passe n\'a pas changé.');
    }
}
