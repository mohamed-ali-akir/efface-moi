<?php

/*
 * Identité de la structure qui exploite l'instance (APP_MODE=structure) : citée dans les lettres, les pages
 * légales et les e-mails. Renseignée par « php artisan structure:install » ; vérifiée au démarrage en production.
 */
return [
    'name' => env('STRUCTURE_NAME'),
    'address' => env('STRUCTURE_ADDRESS'),
    'contact_email' => env('STRUCTURE_CONTACT_EMAIL'),
    // Délégué à la protection des données (ou référent RGPD) de la structure.
    'dpo_email' => env('STRUCTURE_DPO_EMAIL'),
];
