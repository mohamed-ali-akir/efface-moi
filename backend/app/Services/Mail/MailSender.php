<?php

namespace App\Services\Mail;

use App\Models\User;
use Illuminate\Http\Client\ConnectionException;

/**
 * Envoie une lettre AU NOM de l'utilisateur, depuis sa propre adresse.
 * Deux implémentations : GmailSender (réelle) et FakeSender (tests et dev).
 * Le choix se fait dans AppServiceProvider selon config('services.mail_sender').
 */
interface MailSender
{
    /**
     * @return string identifiant du message envoyé (conservé dans l'historique)
     *
     * @throws GoogleAccountDisconnectedException si l'utilisateur a révoqué l'accès
     * @throws MailSendingFailedException erreur certaine : la lettre n'est pas partie (nouvel essai sans risque)
     * @throws ConnectionException pendant l'envoi : la lettre est peut-être partie (ne pas la renvoyer)
     */
    public function send(User $from, string $to, string $subject, string $body): string;
}
