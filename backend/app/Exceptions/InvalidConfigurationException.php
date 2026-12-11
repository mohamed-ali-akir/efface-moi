<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Configuration de production incomplète : l'instance refuse de servir plutôt que d'envoyer des lettres
 * sans identité ou des liens qui mènent ailleurs. Le message liste chaque variable à renseigner.
 */
class InvalidConfigurationException extends RuntimeException
{
    /** @param  list<string>  $problems */
    public function __construct(public readonly array $problems)
    {
        parent::__construct("Configuration incomplète, l'instance ne démarre pas :\n- ".implode("\n- ", $problems)
            ."\nCorrigez le .env (ou lancez « php artisan structure:install »), puis « php artisan config:cache ».");
    }
}
