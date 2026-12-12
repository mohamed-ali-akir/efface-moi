<?php

use App\Exceptions\InvalidConfigurationException;
use App\Support\ConfigValidator;
use Symfony\Component\Process\Process;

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
        'structure.hosting.name' => 'Hébergeur Exemple SAS',
        'structure.hosting.address' => '1 rue des Serveurs, 75000 Paris',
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

/**
 * Démarre l'application dans un AUTRE processus PHP, comme le ferait le serveur web (APP_RUNNING_IN_CONSOLE=false),
 * avec l'environnement donné, et traite une requête GET. Rend [code HTTP, corps].
 *
 * @param  array<string, string>  $env
 * @return array{0: int, 1: string}
 */
function bootHttp(string $uri, array $env): array
{
    $script = <<<'PHP'
        require 'vendor/autoload.php';
        $app = require 'bootstrap/app.php';
        $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
        $response = $kernel->handle(Illuminate\Http\Request::create($argv[1], 'GET', server: ['HTTP_ACCEPT' => 'application/json']));
        echo $response->getStatusCode(), "\n", $response->getContent();
        PHP;

    $base = [
        'APP_RUNNING_IN_CONSOLE' => 'false',
        'APP_ENV' => 'production',
        'APP_KEY' => 'base64:'.base64_encode(str_repeat('k', 32)),
        'APP_URL' => 'https://efface-moi.asso-exemple.test',
        'APP_DEBUG' => 'false',
        'APP_MODE' => 'particulier',
        'APP_DEMO' => 'false',
        'MAIL_SENDER' => 'fake',
        'DB_CONNECTION' => 'sqlite',
        'DB_DATABASE' => ':memory:',
        'CACHE_STORE' => 'array',
        'SESSION_DRIVER' => 'array',
        'QUEUE_CONNECTION' => 'sync',
        'LOG_CHANNEL' => 'null',
        // Pas de cache de configuration : le .env et les variables ci-dessus sont lus.
        'APP_CONFIG_CACHE' => sys_get_temp_dir().'/absent-config-'.getmypid().'.php',
    ];
    $process = new Process([PHP_BINARY, '-r', $script, $uri], base_path(), array_merge($base, $env));
    $process->run();
    [$status, $body] = array_pad(explode("\n", $process->getOutput(), 2), 2, '');

    return [(int) $status, $body.$process->getErrorOutput()];
}

it('[D4.b] démarrage réel en production : configuration valide servie, configuration incomplète refusée', function () {
    // Témoin : configuration complète, la requête est servie.
    [$status] = bootHttp('/api/meta', []);
    expect($status)->toBe(200);

    // APP_DEBUG=true en production : l'application refuse de servir (500), sans rien afficher de la configuration.
    [$status, $body] = bootHttp('/api/meta', ['APP_DEBUG' => 'true']);
    expect($status)->toBe(500)->and($body)->not->toContain('APP_KEY');

    // Mode structure sans identité ni SMTP : refusée aussi.
    [$status] = bootHttp('/api/meta', ['APP_MODE' => 'structure']);
    expect($status)->toBe(500);

    // Faute de frappe dans APP_MODE : refusée, au lieu d'ouvrir l'inscription publique en silence.
    [$status] = bootHttp('/api/meta', ['APP_MODE' => 'struture']);
    expect($status)->toBe(500);
})->group('D4.b');

it('[D4.b] APP_MODE inconnu ou vide refusé', function () {
    foreach (['struture', '', 'production'] as $mode) {
        config(['app.mode' => $mode]);
        expect(implode(' ', ConfigValidator::problems()))->toContain('APP_MODE doit valoir');
    }
})->group('D4.b');

it('[D4.b] APP_DEMO=true refusé en mode structure, et la démo n\'y existe pas', function () {
    config(['app.demo' => true]);

    expect(implode(' ', ConfigValidator::problems()))->toContain('APP_DEMO doit valoir false en mode structure')
        ->and(fn () => ConfigValidator::guardBoot(production: true, console: false))->toThrow(InvalidConfigurationException::class);
    $this->postJson('/api/demo')->assertNotFound();
})->group('D4.b');
