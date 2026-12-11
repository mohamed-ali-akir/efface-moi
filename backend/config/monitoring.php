<?php

/*
 * Supervision : contrôle de santé /up, battements du planificateur et des workers, alertes aux admins.
 */

return [

    // Au-delà, un battement manquant rend /up en 503 (planificateur arrêté, worker bloqué ou tombé).
    'heartbeat_max_age_seconds' => (int) env('MONITORING_HEARTBEAT_MAX_AGE', 300),

    // Le planificateur (cron « schedule:run ») doit battre. Désactivable là où il n'y a pas de cron.
    'expect_scheduler' => (bool) env('MONITORING_EXPECT_SCHEDULER', true),

    // Groupes de files traités par un worker (un par service, voir deploy/). Ignoré avec QUEUE_CONNECTION=sync,
    // où les jobs tournent pendant la requête (démo) et où aucun worker n'existe.
    'workers' => array_values(array_filter(explode(';', (string) env('MONITORING_WORKERS', 'mail,default;scans')))),

    // Webhook optionnel (Slack, Mattermost, ntfy…) : reçoit chaque alerte en JSON, en plus de l'e-mail aux admins.
    'webhook_url' => env('MONITORING_WEBHOOK_URL'),

    // Un même type d'alerte (même job en échec, par exemple) n'est renvoyé qu'après ce délai.
    'alert_cooldown_minutes' => (int) env('MONITORING_ALERT_COOLDOWN', 60),
];
