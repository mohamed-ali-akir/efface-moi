<?php

use App\Exceptions\InvalidConfigurationException;
use App\Support\ConfigValidator;

/*
 * Validation de la configuration au démarrage en production. L'environnement est fourni par le test
 * (config()), jamais lu dans le vrai .env.
 */

beforeEach(function () {
    config([
        'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)),
        'app.url' => 'https://efface-moi.asso-exemple.test',
        'app.debug' => false,
        'app.mode' => 'structure',
        'structure.name' => 'Asso Exemple',
        'structure.address' => '3 rue des Lilas, 71100 Chalon-sur-Saône',
        'structure.contact_email' => 'contact@asso-exemple.test',
        'structure.dpo_email' => 'dpo@asso-exemple.test',
        'services.mail_sender' => 'smtp',
        'mail.default' => 'smtp',
        'mail.mailers.smtp.host' => 'smtp.asso-exemple.test',
        'mail.from.address' => 'envoi@asso-exemple.test',
    ]);
});

it('[D4.b] accepte une configuration de structure complète', function () {
    expect(ConfigValidator::problems())->toBe([]);
    ConfigValidator::guardBoot(production: true, console: false);
})->group('D4.b');

it('[D4.b] donne un message clair par manque : identité, APP_URL, SMTP, APP_MODE', function (array $config, string $message) {
    config($config);

    expect(ConfigValidator::problems())->toHaveCount(1)
        ->and(ConfigValidator::problems()[0])->toContain($message);
})->with([
    'nom' => [['structure.name' => ''], 'STRUCTURE_NAME manquant'],
    'adresse' => [['structure.address' => null], 'STRUCTURE_ADDRESS manquant'],
    'contact' => [['structure.contact_email' => null], 'STRUCTURE_CONTACT_EMAIL manquant'],
    'contact invalide' => [['structure.contact_email' => 'pas-une-adresse'], 'STRUCTURE_CONTACT_EMAIL n\'est pas une adresse e-mail valide'],
    'DPO' => [['structure.dpo_email' => '  '], 'STRUCTURE_DPO_EMAIL manquant'],
    'APP_URL locale' => [['app.url' => 'http://localhost:5173'], 'APP_URL doit être l\'adresse publique du site en https'],
    'APP_URL en http' => [['app.url' => 'http://efface-moi.asso-exemple.test'], 'APP_URL doit être l\'adresse publique du site en https'],
    'APP_DEBUG' => [['app.debug' => true], 'APP_DEBUG doit valoir false'],
    'APP_KEY' => [['app.key' => ''], 'APP_KEY manquante'],
    'mailer' => [['mail.default' => 'log'], 'MAIL_MAILER doit valoir smtp'],
    'hôte SMTP' => [['mail.mailers.smtp.host' => '127.0.0.1'], 'MAIL_HOST manquant'],
    'expéditeur' => [['mail.from.address' => 'no-reply@example.com'], 'MAIL_FROM_ADDRESS manquante'],
    'canal Gmail en structure' => [['services.mail_sender' => 'gmail'], 'MAIL_SENDER doit valoir smtp en mode structure'],
])->group('D4.b');

it('[D4.b] refuse de démarrer en production avec la liste de tous les manques', function () {
    config(['structure.dpo_email' => null, 'app.url' => 'http://localhost']);

    try {
        ConfigValidator::guardBoot(production: true, console: false);
        $this->fail('Le démarrage aurait dû être refusé.');
    } catch (InvalidConfigurationException $e) {
        expect($e->problems)->toHaveCount(2)
            ->and($e->getMessage())->toContain('STRUCTURE_DPO_EMAIL manquant')
            ->toContain('APP_URL doit être')
            ->toContain('structure:install');
    }
})->group('D4.b');

it('[D4.b] ne bloque ni hors production ni en console (installation, migrations, structure:check)', function () {
    config(['structure.name' => null]);

    ConfigValidator::guardBoot(production: false, console: false);
    ConfigValidator::guardBoot(production: true, console: true);

    expect(ConfigValidator::problems())->not->toBe([]);
})->group('D4.b');

it('[D4.b] le mode particulier (démo publique) n\'exige ni identité de structure ni SMTP', function () {
    config(['app.mode' => 'particulier', 'services.mail_sender' => 'fake', 'mail.default' => 'log', 'structure.name' => null, 'structure.dpo_email' => null]);

    expect(ConfigValidator::problems())->toBe([]);
})->group('D4.b');

it('[D4.b] le démarrage de l\'application appelle la validation (AppServiceProvider)', function () {
    $source = (string) file_get_contents(app_path('Providers/AppServiceProvider.php'));

    expect($source)->toContain('ConfigValidator::guardBoot($this->app->isProduction(), $this->app->runningInConsole());');
})->group('D4.b');
