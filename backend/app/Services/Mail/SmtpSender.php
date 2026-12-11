<?php

namespace App\Services\Mail;

use App\Models\User;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Envoie une lettre par le serveur SMTP de l'instance (MAIL_MAILER=smtp, réglages MAIL_*).
 *
 * Expéditeur : l'adresse de la structure (MAIL_FROM_ADDRESS, nom STRUCTURE_NAME), jamais celle de l'agent.
 * Réponses : MAIL_REPLY_TO si renseignée. Copie à l'agent auteur si MAIL_COPY_AGENT=true.
 * Le Message-ID est fixé ici et renvoyé : il est conservé dans l'historique de la demande.
 */
class SmtpSender implements MailSender
{
    public function send(User $from, string $to, string $subject, string $body): string
    {
        $address = (string) config('mail.from.address');
        $messageId = Str::uuid().'@'.(Str::after($address, '@') ?: 'localhost');
        $name = (string) (config('team.structure_name') ?: config('mail.from.name'));
        $replyTo = config('services.smtp_sender.reply_to');
        $copyAgent = (bool) config('services.smtp_sender.copy_agent');

        try {
            Mail::raw($body, function (Message $message) use ($from, $to, $subject, $address, $name, $replyTo, $copyAgent, $messageId) {
                $message->from($address, $name)->to($to)->subject($subject);
                if (is_string($replyTo) && $replyTo !== '') {
                    $message->replyTo($replyTo);
                }
                if ($copyAgent) {
                    $message->cc($from->email);
                }
                $message->getSymfonyMessage()->getHeaders()->addIdHeader('Message-ID', $messageId);
            });
        } catch (TransportExceptionInterface $exception) {
            // Code SMTP 5xx (adresse inconnue, message refusé) : refus définitif, inutile de réessayer.
            $code = (int) $exception->getCode();
            if ($code >= 500 && $code < 600) {
                throw new MailRejectedException($code);
            }
            // 4xx (boîte pleine, serveur occupé) ou pas de réponse : le job retente, puis l'historique dit « envoi échoué ».
            throw new MailSendingFailedException('Le serveur SMTP n\'a pas pu envoyer le message.', previous: $exception);
        }

        return $messageId;
    }
}
