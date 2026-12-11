<?php

namespace App\Services\Mail;

use RuntimeException;

/**
 * Refus définitif du serveur d'envoi (SMTP 5xx : adresse inexistante, message refusé…). Réessayer
 * donnerait le même refus : le job s'arrête et l'historique l'affiche. Le message ne contient jamais
 * de donnée personnelle ; seul le code SMTP est conservé.
 */
class MailRejectedException extends RuntimeException
{
    public function __construct(public readonly int $smtpCode)
    {
        parent::__construct("Le serveur d'envoi a refusé définitivement le message (code {$smtpCode}).");
    }
}
