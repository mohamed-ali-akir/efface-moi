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
    // Directeur de la publication (mentions légales, LCEN art. 6) : à défaut, le représentant légal de la structure.
    'publication_director' => env('STRUCTURE_PUBLICATION_DIRECTOR'),

    // Hébergeur du site (mentions légales) et pays où sont les serveurs (code ISO à deux lettres).
    'hosting' => [
        'name' => env('STRUCTURE_HOSTING_NAME'),
        'address' => env('STRUCTURE_HOSTING_ADDRESS'),
        'country' => env('STRUCTURE_HOSTING_COUNTRY', 'FR'),
    ],

    // Fournisseur du serveur d'envoi SMTP, s'il n'est pas l'hébergeur (nom affiché ; MAIL_HOST à défaut), et pays.
    'smtp_provider' => [
        'name' => env('STRUCTURE_SMTP_PROVIDER'),
        'country' => env('STRUCTURE_SMTP_COUNTRY', 'FR'),
    ],
];
