<?php

namespace App\Enums;

/**
 * Moyen par lequel la demande est partie. Il fixe la date de réception, point de départ du délai (art. 12.3).
 */
enum SendMethod: string
{
    case Email = 'email';
    case Form = 'form';
    case Post = 'post';

    /** E-mail et formulaire sont reçus le jour de l'envoi ; un courrier, à la date de l'accusé de réception. */
    public function receivedOnSending(): bool
    {
        return $this !== self::Post;
    }
}
