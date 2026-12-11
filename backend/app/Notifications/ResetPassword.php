<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * E-mail de réinitialisation du mot de passe. Le lien pointe vers la page React
 * /reset-password/{token}?email=..., qui renvoie ensuite le jeton à l'API.
 *
 * En file d'attente (ShouldQueue) : « mot de passe oublié » répond aussi vite pour une adresse connue
 * que pour une inconnue (sinon le temps d'envoi de l'e-mail trahirait qu'un compte existe).
 * ShouldBeEncrypted : le jeton attend le worker dans la table "jobs" ; il y est chiffré (APP_KEY),
 * comme il est haché dans password_reset_tokens.
 */
class ResetPassword extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    /** Compte supprimé avant le passage du worker : le job est abandonné sans erreur. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(public string $token)
    {
        // E-mail : file « mail », traitée sans attendre les scans.
        $this->onQueue('mail');
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $minutes = config('auth.passwords.users.expire');

        return (new MailMessage)
            ->subject('Réinitialisation de votre mot de passe')
            ->line('Vous recevez cet e-mail car une réinitialisation du mot de passe a été demandée pour votre compte.')
            ->action('Choisir un nouveau mot de passe', $this->resetUrl($notifiable))
            ->line("Ce lien expire dans {$minutes} minutes.")
            ->line('Si vous n\'êtes pas à l\'origine de cette demande, ignorez cet e-mail : votre mot de passe reste inchangé.');
    }

    public function resetUrl(object $notifiable): string
    {
        // Le front et l'API partagent le même domaine. Le lien est construit par le worker, hors requête :
        // url() n'a alors que APP_URL, qui doit être l'adresse publique exacte (deploy/README.md, étape 5).
        return url('/reset-password/'.$this->token.'?email='.urlencode($notifiable->getEmailForPasswordReset()));
    }
}
