<?php

/*
 * Journal de sécurité (table security_events, consultable par les admins).
 */
return [
    // Durée de conservation, en jours ; au-delà, la purge quotidienne (model:prune) efface les lignes.
    'log_retention_days' => (int) env('SECURITY_LOG_RETENTION_DAYS', 365),
];
