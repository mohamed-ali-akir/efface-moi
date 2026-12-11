<?php

/*
 * Sauvegardes de l'instance (php artisan backup:run, backup:restore) : base de données et mandats, chiffrés.
 */
return [
    // Clé de chiffrement des sauvegardes (« base64:… », 32 octets), DISTINCTE d'APP_KEY et gardée hors du serveur
    // avec APP_KEY : un vol du dossier des sauvegardes seul ne donne rien. Générée par « php artisan backup:key ».
    'key' => env('BACKUP_KEY'),

    // Dossier des sauvegardes sur le disque « local » (storage/app/private), et nombre de sauvegardes gardées.
    'directory' => env('BACKUP_DIRECTORY', 'backups'),
    'keep' => (int) env('BACKUP_KEEP', 14),

    // Tables éphémères, non sauvegardées : cache, sessions, files d'attente, jetons de mot de passe.
    'skip_tables' => ['cache', 'cache_locks', 'sessions', 'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens'],

    // Fichiers du disque « local » sauvegardés avec la base (mandats chiffrés).
    'file_directories' => ['mandates'],
];
