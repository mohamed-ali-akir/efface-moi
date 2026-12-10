<?php

/*
 * Équipe d'une instance en mode structure (APP_MODE=structure, voir config/app.php).
 */
return [
    // Durée de validité d'un lien d'invitation, en jours.
    'invitation_days' => (int) env('TEAM_INVITATION_DAYS', 7),

    // Nom de la structure, cité dans les lettres envoyées au nom d’un usager (« pour … »). Facultatif.
    'structure_name' => env('STRUCTURE_NAME'),
];
