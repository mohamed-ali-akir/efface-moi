<?php

use App\Enums\UserRole;
use App\Models\User;
use App\Notifications\ResetPassword;
use Dotenv\Dotenv;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

/*
 * Installation d'une structure. Le .env écrit est un fichier temporaire fourni par le test (--env-file) :
 * jamais le vrai .env de l'application.
 */

beforeEach(function () {
    $this->envFile = tempnam(sys_get_temp_dir(), 'env-test-');
    file_put_contents($this->envFile, "APP_NAME=efface-moi\nAPP_MODE=particulier\nMAIL_MAILER=log\n");
});

afterEach(function () {
    @unlink($this->envFile);
});

/** @return array<string, string> */
function installOptions(array $overrides = []): array
{
    return array_merge([
        '--name' => 'Asso Défense "Conso" & Co',
        '--address' => '3 rue des Lilas, 71100 Chalon-sur-Saône',
        '--contact' => 'contact@asso-exemple.test',
        '--dpo' => 'dpo@asso-exemple.test',
        '--hosting-name' => 'Hébergeur Exemple SAS',
        '--hosting-address' => '1 rue des Serveurs, 75000 Paris',
        '--admin-name' => 'Claire Martin',
        '--admin-email' => 'claire@asso-exemple.test',
        '--smtp-host' => 'smtp.asso-exemple.test',
        '--smtp-port' => '587',
        '--smtp-username' => 'envoi@asso-exemple.test',
        '--smtp-password' => 'p@ss $ecret #1',
        '--from' => 'envoi@asso-exemple.test',
        '--no-interaction' => true,
    ], $overrides);
}

it('[D4.a] écrit l\'identité et le SMTP dans le .env fourni et crée le premier admin, sans mot de passe affiché', function () {
    Notification::fake();

    $this->artisan('structure:install', installOptions(['--env-file' => $this->envFile]))
        ->doesntExpectOutputToContain('p@ss $ecret #1')
        ->assertSuccessful();

    // Relu par le même analyseur que Laravel : guillemets, $, # et espaces conservés tels quels.
    $env = Dotenv::parse((string) file_get_contents($this->envFile));
    expect($env)->toMatchArray([
        'APP_NAME' => 'efface-moi',
        'APP_MODE' => 'structure',
        'STRUCTURE_NAME' => 'Asso Défense "Conso" & Co',
        'STRUCTURE_ADDRESS' => '3 rue des Lilas, 71100 Chalon-sur-Saône',
        'STRUCTURE_CONTACT_EMAIL' => 'contact@asso-exemple.test',
        'STRUCTURE_DPO_EMAIL' => 'dpo@asso-exemple.test',
        'MAIL_SENDER' => 'smtp',
        'MAIL_MAILER' => 'smtp',
        'MAIL_HOST' => 'smtp.asso-exemple.test',
        'MAIL_PORT' => '587',
        'MAIL_PASSWORD' => 'p@ss $ecret #1',
        'MAIL_FROM_ADDRESS' => 'envoi@asso-exemple.test',
    ]);
    expect(substr_count((string) file_get_contents($this->envFile), 'MAIL_MAILER='))->toBe(1);

    $admin = User::where('email', 'claire@asso-exemple.test')->sole();
    expect($admin->role)->toBe(UserRole::Admin)
        ->and($admin->isActive())->toBeTrue()
        ->and($admin->hasVerifiedEmail())->toBeTrue()
        ->and($admin->profile->first_name)->toBe('Claire')
        ->and($admin->profile->last_name)->toBe('Martin');
    // Il choisit son mot de passe par le lien reçu.
    Notification::assertSentTo($admin, ResetPassword::class);
})->group('D4.a');

it('[D4.a] refuse une installation incomplète ou invalide, sans rien écrire', function () {
    $before = (string) file_get_contents($this->envFile);

    $this->artisan('structure:install', installOptions(['--env-file' => $this->envFile, '--dpo' => '', '--contact' => 'pas-une-adresse']))
        ->expectsOutputToContain('--dpo')
        ->expectsOutputToContain('--contact')
        ->assertFailed();

    expect((string) file_get_contents($this->envFile))->toBe($before)
        ->and(User::count())->toBe(0);
})->group('D4.a');

it('[D4.a] ne crée pas un second admin : les suivants s\'invitent depuis l\'application', function () {
    User::factory()->admin()->create(['email_verified_at' => now()]);

    $this->artisan('structure:install', installOptions(['--env-file' => $this->envFile]))
        ->expectsOutputToContain('déjà un admin')
        ->assertFailed();

    expect(User::where('email', 'claire@asso-exemple.test')->exists())->toBeFalse();
})->group('D4.a');

it('[D4.a] demande chaque valeur quand aucune option n\'est donnée, le mot de passe SMTP sans écho', function () {
    Notification::fake();
    $options = installOptions();
    unset($options['--no-interaction']);

    $command = $this->artisan('structure:install', ['--env-file' => $this->envFile])
        ->expectsQuestion('Nom de la structure', $options['--name'])
        ->expectsQuestion('Adresse postale de la structure', $options['--address'])
        ->expectsQuestion('Adresse e-mail de contact des usagers', $options['--contact'])
        ->expectsQuestion('Adresse e-mail du DPO ou du référent RGPD', $options['--dpo'])
        ->expectsQuestion('Hébergeur du site (raison sociale)', $options['--hosting-name'])
        ->expectsQuestion('Adresse de l\'hébergeur', $options['--hosting-address'])
        ->expectsQuestion('Prénom et nom du premier admin', $options['--admin-name'])
        ->expectsQuestion('Adresse e-mail du premier admin', $options['--admin-email'])
        ->expectsQuestion('Serveur SMTP (ex. smtp-asso.alwaysdata.net)', $options['--smtp-host'])
        ->expectsQuestion('Identifiant SMTP', $options['--smtp-username'])
        ->expectsQuestion('Mot de passe SMTP', $options['--smtp-password'])
        ->expectsQuestion('Adresse d\'envoi des lettres', $options['--from']);

    $command->assertSuccessful()->run();
    expect(Dotenv::parse((string) file_get_contents($this->envFile))['STRUCTURE_NAME'])->toBe($options['--name']);
})->group('D4.a');

/** Configuration complète d'une instance de structure, fournie par le test. */
function completeStructureConfig(): void
{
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
}

it('[D4.c] structure:check valide la configuration et envoie un e-mail de test au transport configuré', function () {
    completeStructureConfig();
    $transport = new ArrayTransport;
    Mail::mailer('smtp')->setSymfonyTransport($transport);

    $this->artisan('structure:check')
        ->expectsOutputToContain('Configuration complète')
        ->expectsOutputToContain('E-mail de test remis')
        ->assertSuccessful();

    $sent = $transport->messages()->map(fn (SentMessage $m) => $m->getOriginalMessage())->sole();
    expect($sent->getTo()[0]->getAddress())->toBe('contact@asso-exemple.test')
        ->and($sent->getFrom()[0]->getAddress())->toBe('envoi@asso-exemple.test')
        ->and($sent->getSubject())->toContain('Asso Exemple');
})->group('D4.c');

it('[D4.c] structure:check échoue avec un message clair si le serveur SMTP refuse', function () {
    completeStructureConfig();
    Mail::mailer('smtp')->setSymfonyTransport(new class extends AbstractTransport
    {
        protected function doSend(SentMessage $message): void
        {
            throw new TransportException('Authentification refusée');
        }

        public function __toString(): string
        {
            return 'refus://';
        }
    });

    $this->artisan('structure:check', ['--to' => 'test@asso-exemple.test'])
        ->expectsOutputToContain('Envoi de l\'e-mail de test impossible')
        ->expectsOutputToContain('MAIL_PASSWORD')
        ->assertFailed();
})->group('D4.c');

it('[D4.c] structure:check n\'envoie rien tant que la configuration est incomplète', function () {
    completeStructureConfig();
    config(['structure.dpo_email' => null]);
    $transport = new ArrayTransport;
    Mail::mailer('smtp')->setSymfonyTransport($transport);

    $this->artisan('structure:check')->expectsOutputToContain('STRUCTURE_DPO_EMAIL manquant')->assertFailed();
    expect($transport->messages())->toHaveCount(0);
})->group('D4.c');
