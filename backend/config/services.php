<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
    ],

    // Implémentation de MailSender utilisée pour envoyer les demandes : "fake", "gmail" (compte Gmail de
    // chaque utilisateur) ou "smtp" (serveur SMTP de l'instance, réglages MAIL_*, adresse de la structure).
    'mail_sender' => env('MAIL_SENDER', 'fake'),

    'smtp_sender' => [
        // Adresse de réponse des lettres envoyées par SMTP (vide : les réponses vont à MAIL_FROM_ADDRESS).
        'reply_to' => env('MAIL_REPLY_TO'),
        // Copie (Cc) de chaque lettre à l'agent qui l'envoie.
        'copy_agent' => (bool) env('MAIL_COPY_AGENT', false),
    ],

    // Quotas d'envoi quotidiens (demandes + relances) : par agent, et pour toute l'instance (0 = aucun).
    'daily_send_limit' => (int) env('DAILY_SEND_LIMIT', 10),
    'daily_send_limit_instance' => (int) env('DAILY_SEND_LIMIT_INSTANCE', 0),

];
