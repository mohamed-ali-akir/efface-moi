<?php

use App\Exceptions\InvalidConfigurationException;
use App\Support\ConfigValidator;

/*
 * Documents légaux d'une instance de structure : identité en configuration, mentions légales et politique de
 * confidentialité calculées depuis cette configuration (/api/legal), démarrage refusé sans identité.
 */

beforeEach(function () {
    config([
        'app.mode' => 'structure',
        'structure.name' => 'Asso Exemple',
        'structure.address' => '3 rue des Lilas, 71100 Chalon-sur-Saône',
        'structure.contact_email' => 'contact@asso-exemple.test',
        'structure.dpo_email' => 'dpo@asso-exemple.test',
        'structure.publication_director' => 'Claire Martin, présidente',
        'structure.hosting' => ['name' => 'Hébergeur Exemple SAS', 'address' => '1 rue des Serveurs, 75000 Paris', 'country' => 'FR'],
        'structure.smtp_provider' => ['name' => 'Courrier Exemple', 'country' => 'FR'],
        'services.mail_sender' => 'smtp',
        'mail.mailers.smtp.host' => 'smtp.asso-exemple.test',
        'scanner.search.provider' => 'searxng',
        'scanner.search.searxng_url' => 'https://recherche.asso-exemple.test',
        'monitoring.webhook_url' => null,
    ]);
});

it('[C4.a] l\'identité de la structure vient de la configuration et paraît telle quelle', function () {
    $legal = $this->getJson('/api/legal')->assertOk()->json();

    expect($legal['operator'])->toBe([
        'name' => 'Asso Exemple',
        'address' => '3 rue des Lilas, 71100 Chalon-sur-Saône',
        'contact_email' => 'contact@asso-exemple.test',
        'dpo_email' => 'dpo@asso-exemple.test',
        'publication_director' => 'Claire Martin, présidente',
    ])->and($legal['hosting'])->toBe(['name' => 'Hébergeur Exemple SAS', 'address' => '1 rue des Serveurs, 75000 Paris', 'country' => 'FR']);

    // Changer la configuration change la page.
    config(['structure.name' => 'Autre Asso', 'structure.publication_director' => null]);
    expect($this->getJson('/api/legal')->json('operator.publication_director'))->toBe('Le représentant légal de Autre Asso');
})->group('C4.a');

it('[C4.a] la page n\'existe pas pour l\'instance d\'un particulier', function () {
    config(['app.mode' => 'particulier']);

    $this->getJson('/api/legal')->assertNotFound();
})->group('C4.a');

it('[C4.b] chaque traitement a sa base légale, ses données, sa durée et ses destinataires', function () {
    $processings = $this->getJson('/api/legal')->json('processings');

    expect($processings)->toHaveCount(5);
    foreach ($processings as $p) {
        expect($p['legal_basis'])->toMatch('/art\. (6\.1\.[a-f]|32)/')
            ->and($p['data'])->not->toBe('')
            ->and($p['retention'])->not->toBe('')
            ->and($p['recipients'])->not->toBeEmpty();
    }
    // Les durées sont celles du code de purge et des sauvegardes, lues dans la configuration.
    config(['scanner.scan.dismissed_findings_retention_months' => 3, 'backup.keep' => 7, 'security.log_retention_days' => 180]);
    $text = json_encode($this->getJson('/api/legal')->json('processings'), JSON_UNESCAPED_UNICODE);
    expect($text)->toContain('Résultats écartés : 3 mois')->toContain('Les 7 dernières sauvegardes')->toContain('180 jours')
        ->toContain('12 mois après la clôture');
})->group('C4.b');

it('[C4.b] sous-traitants : hébergeur, SMTP et moteurs du scanner, selon la configuration', function () {
    $subprocessors = collect($this->getJson('/api/legal')->json('subprocessors'));

    expect($subprocessors->pluck('name')->all())->toBe([
        'Hébergeur Exemple SAS',
        'Courrier Exemple',
        'Métamoteur SearXNG (recherche.asso-exemple.test)',
        'API Recherche d\'entreprises de l\'État (recherche-entreprises.api.gouv.fr)',
    ]);

    // Sans moteur de recherche configuré, il n'est pas cité ; sans nom de fournisseur SMTP, le serveur l'est.
    config(['scanner.search.provider' => 'none', 'structure.smtp_provider.name' => null]);
    $names = collect($this->getJson('/api/legal')->json('subprocessors'))->pluck('name');
    expect($names)->not->toContain('Métamoteur SearXNG (recherche.asso-exemple.test)')
        ->and($names)->toContain('Serveur SMTP smtp.asso-exemple.test');

    // Le moteur de recherche figure aussi parmi les destinataires du traitement « recherche en ligne ».
    config(['scanner.search.provider' => 'searxng']);
    expect($this->getJson('/api/legal')->json('processings.2.recipients'))->toContain('Métamoteur SearXNG (recherche.asso-exemple.test)');
    // Les données envoyées au métamoteur sont toutes nommées : nom, e-mail et téléphone (WebSearchSource).
    $searx = collect($this->getJson('/api/legal')->json('subprocessors'))->firstWhere('kind', 'search');
    expect($searx['role'])->toContain('nom de l\'usager')->toContain('adresse e-mail')->toContain('numéro de téléphone');
})->group('C4.b');

it('[C4.b] transferts hors UE : listés avec leur garantie, aucun si tout reste dans l\'EEE', function () {
    expect($this->getJson('/api/legal')->json('transfers'))->toBe([]);

    config(['services.mail_sender' => 'gmail', 'structure.hosting.country' => 'CH']);
    $transfers = $this->getJson('/api/legal')->json('transfers');

    expect(collect($transfers)->pluck('country')->all())->toBe(['CH', 'US', 'CH'])
        ->and($transfers[1]['name'])->toBe('Google LLC (Gmail)')
        ->and($transfers[1]['safeguard'])->toContain('Data Privacy Framework')
        ->and($transfers[0]['safeguard'])->toContain('Clauses contractuelles types');
})->group('C4.b');

it('[C4.c] démarrage refusé en production si l\'identité ou l\'hébergeur manque', function () {
    config([
        'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)),
        'app.url' => 'https://efface-moi.asso-exemple.test',
        'app.debug' => false,
        'app.demo' => false,
        'mail.default' => 'smtp',
        'mail.from.address' => 'envoi@asso-exemple.test',
    ]);
    expect(ConfigValidator::problems())->toBe([]);

    foreach ([
        'structure.name' => 'STRUCTURE_NAME', 'structure.address' => 'STRUCTURE_ADDRESS',
        'structure.dpo_email' => 'STRUCTURE_DPO_EMAIL', 'structure.hosting.name' => 'STRUCTURE_HOSTING_NAME',
        'structure.hosting.address' => 'STRUCTURE_HOSTING_ADDRESS',
    ] as $key => $variable) {
        $saved = config($key);
        config([$key => null]);
        expect(implode(' ', ConfigValidator::problems()))->toContain("{$variable} manquant")
            ->and(fn () => ConfigValidator::guardBoot(production: true, console: false))->toThrow(InvalidConfigurationException::class);
        config([$key => $saved]);
    }
})->group('C4.c');
