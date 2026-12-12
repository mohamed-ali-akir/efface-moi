<?php

/*
 * Durées de conservation (RGPD, art. 5.1.e). Purges lancées chaque jour par « model:prune » et
 * « agents:review-inactive » (routes/console.php). À reporter dans le registre des traitements
 * (docs/legal/registre-des-traitements.md) si la structure les change.
 */
return [
    // Demandes clôturées : supprimées ce nombre de mois après leur clôture (closed_at).
    'requests_months' => (int) env('RETENTION_REQUESTS_MONTHS', 12),

    // Dossiers d'usagers sans demande en cours ni mandat valide, et sans activité depuis ce nombre de mois :
    // supprimés avec leurs demandes, recherches et mandats.
    'beneficiaries_months' => (int) env('RETENTION_BENEFICIARIES_MONTHS', 24),

    // Mandats expirés ou révoqués depuis ce nombre de mois : supprimés, fichier compris.
    'mandates_months' => (int) env('RETENTION_MANDATES_MONTHS', 12),

    // Comptes d'agents désactivés, ou sans connexion, depuis ce nombre de mois : signalés aux admins…
    'agents_inactive_months' => (int) env('RETENTION_AGENTS_INACTIVE_MONTHS', 12),

    // …puis anonymisés ce nombre de jours après le signalement, sauf reconnexion ou réactivation entre-temps.
    'agents_anonymize_after_days' => (int) env('RETENTION_AGENTS_ANONYMIZE_DAYS', 30),
];
