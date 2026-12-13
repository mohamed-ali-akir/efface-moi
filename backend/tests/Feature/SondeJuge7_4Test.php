<?php

it('reflète dans /api/legal les durées de conservation configurées dans config/retention.php', function () {
    config([
        'app.mode' => 'structure',
        'structure.name' => 'Asso Exemple',
        'structure.address' => '3 rue des Lilas, 71100 Chalon-sur-Saône',
        'structure.contact_email' => 'contact@asso-exemple.test',
        'structure.dpo_email' => 'dpo@asso-exemple.test',
        'structure.hosting' => ['name' => 'Hébergeur Exemple', 'address' => '1 rue des Serveurs, 75000 Paris', 'country' => 'FR'],
        'retention.requests_months' => 18,
        'retention.beneficiaries_months' => 30,
        'retention.mandates_months' => 6,
        'retention.agents_inactive_months' => 9,
        'retention.agents_anonymize_after_days' => 45,
    ]);

    $processings = $this->getJson('/api/legal')->assertOk()->json('processings');
    $text = json_encode($processings, JSON_UNESCAPED_UNICODE);

    expect($text)
        ->toContain('18 mois')
        ->not->toContain('12 mois après la clôture')
        ->toContain('6 mois')
        ->toContain('9 mois');
});
