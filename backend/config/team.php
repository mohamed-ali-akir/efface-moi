<?php

/*
 * Équipe d'une instance en mode structure (APP_MODE=structure, voir config/app.php).
 */
return [
    // Durée de validité d'un lien d'invitation, en jours.
    'invitation_days' => (int) env('TEAM_INVITATION_DAYS', 7),

    // Nom de la structure, cité dans les lettres envoyées au nom d’un usager (« pour … »). Facultatif.
    'structure_name' => env('STRUCTURE_NAME'),

    // Un contact d'organisme vérifié depuis plus de ce nombre de mois est signalé « à revérifier ».
    'reverify_contacts_after_months' => (int) env('ORGANIZATION_REVERIFY_MONTHS', 12),
];
