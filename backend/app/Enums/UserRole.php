<?php

namespace App\Enums;

/**
 * Rôle dans l'instance d'une structure : l'admin gère l'équipe, l'agent traite les dossiers.
 * En mode particulier, chaque compte est un agent sans équipe.
 */
enum UserRole: string
{
    case Admin = 'admin';
    case Agent = 'agent';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrateur',
            self::Agent => 'Agent',
        };
    }
}
