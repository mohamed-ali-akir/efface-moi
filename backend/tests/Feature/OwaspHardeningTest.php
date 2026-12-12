<?php

use App\Models\User;
use App\Notifications\RegistrationAttempted;
use App\Notifications\VerifyEmail;
use App\Services\Web\FetchException;
use App\Services\Web\FetchFailure;
use App\Services\Web\GuardedUrl;
use App\Services\Web\HostResolver;
use App\Services\Web\SafeHttpClient;
use App\Services\Web\UnsafeUrlException;
use App\Services\Web\UrlGuard;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Process\Process;

/*
 * Constats ouverts de docs/OWASP.md, fermés et prouvés : M1 (IP contactée = IP vérifiée), F1 (Permissions-Policy),
 * F4 (pas d'énumération des comptes à l'inscription).
 */

/** Serveur « php -S » local, lancé une fois pour le fichier ; renvoie son port. */
function owaspLocalServer(): int
{
    static $port = null;
    if ($port !== null) {
        return $port;
    }
    $socket = stream_socket_server('tcp://127.0.0.1:0');
    $port = (int) substr(strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
    fclose($socket);

    $process = new Process([PHP_BINARY, '-S', '127.0.0.1:'.$port, __DIR__.'/../Support/serveur-local.php']);
    $process->setTimeout(30);
    $process->start();
    $deadline = microtime(true) + 10;
    while (@fsockopen('127.0.0.1', $port) === false) {
        if (microtime(true) > $deadline) {
            throw new RuntimeException('serveur local muet');
        }
        usleep(50_000);
    }
    $process->setTimeout(null);
    register_shutdown_function(fn () => $process->stop(0));

    return $port;
}

/** Client dont le garde renvoie la cible donnée telle quelle (le vrai UrlGuard refuserait 127.0.0.1). */
function clientFor(GuardedUrl $target): SafeHttpClient
{
    return new SafeHttpClient(new class($target) extends UrlGuard
    {
        public function __construct(private readonly GuardedUrl $target) {}

        public function check(string $url): GuardedUrl
        {
            return $this->target;
        }
    });
}

it('[C7.a] OWASP-M1 : réponse jetée si cURL ne s\'est pas connecté à l\'IP vérifiée', function () {
    // Vraie requête cURL : le TestCase bloque d'ordinaire toute requête sortante.
    Http::allowStrayRequests();
    $port = owaspLocalServer();
    // Divergence d'analyse simulée : le garde a lu un autre nom d'hôte que cURL. L'entrée CURLOPT_RESOLVE vise ce
    // nom-là (autre-nom.test → 127.0.0.2) ; cURL, lui, se connecte à l'hôte de l'URL, 127.0.0.1. C'est le cas que
    // M1 décrit : l'épinglage tombe sans erreur, et seule la comparaison des IP le voit.
    $url = "http://127.0.0.1:{$port}/";
    $diverging = new GuardedUrl($url, 'http', 'autre-nom.test', $port, '127.0.0.2');

    expect(fn () => clientFor($diverging)->get($url, 'text/html'))
        ->toThrow(fn (FetchException $e) => expect($e->failure)->toBe(FetchFailure::UnsafeUrl));

    // Témoin : même requête, IP vérifiée = IP contactée, elle passe.
    $pinned = new GuardedUrl($url, 'http', '127.0.0.1', $port, '127.0.0.1');
    expect(clientFor($pinned)->get($url, 'text/html')['status'])->toBeInt();
})->group('C7.a');

it('[C7.a] OWASP-M1 : un nom d\'hôte non ASCII est refusé avant toute résolution', function () {
    $resolver = new class implements HostResolver
    {
        public int $calls = 0;

        public function resolve(string $host): array
        {
            $this->calls++;

            return ['93.184.216.34'];
        }
    };
    $guard = new UrlGuard($resolver);

    foreach (['http://exämple.fr/', 'https://аpple.com/', "http://exa\u{200B}mple.fr/"] as $url) {
        expect(fn () => $guard->check($url))->toThrow(UnsafeUrlException::class);
    }
    expect($resolver->calls)->toBe(0)
        // La forme ASCII (punycode) d'un nom internationalisé reste acceptée.
        ->and($guard->check('http://xn--exmple-cua.fr/')->ip)->toBe('93.184.216.34');
})->group('C7.a');

it('[C7.b] OWASP-F1 : Permissions-Policy envoyé par Nginx (partout) et par le .htaccess de la démo', function () {
    $read = fn (string $path) => str_replace("\r\n", "\n", (string) file_get_contents(base_path('../deploy/'.$path)));
    $nginx = $read('nginx.conf');
    $value = '"camera=(), microphone=(), geolocation=(), payment=(), usb=()"';

    // Nginx : un add_header dans un bloc location remplace ceux du serveur ; chaque bloc qui en a doit l'avoir.
    $blocks = substr_count($nginx, 'add_header Referrer-Policy');
    expect($blocks)->toBeGreaterThanOrEqual(2)
        ->and(substr_count($nginx, "add_header Permissions-Policy {$value} always;"))->toBe($blocks)
        ->and($read('alwaysdata/.htaccess'))->toContain("Header always set Permissions-Policy {$value}");
})->group('C7.b');

it('[C7.c] OWASP-F4 : l\'inscription répond pareil que l\'adresse soit libre ou déjà prise', function () {
    Notification::fake();
    config(['app.mode' => 'particulier']);
    $owner = User::factory()->create(['email' => 'pris@exemple.test', 'password' => 'ancien-mot-de-passe']);
    $payload = fn (string $email) => ['first_name' => 'Camille', 'last_name' => 'Martin', 'email' => $email,
        'password' => 'un-mot-de-passe-solide', 'password_confirmation' => 'un-mot-de-passe-solide'];

    $taken = fromSpa()->postJson('/api/register', $payload('pris@exemple.test'));
    $this->assertGuest();
    $free = fromSpa()->postJson('/api/register', $payload('libre@exemple.test'));
    $this->assertGuest();

    expect($taken->status())->toBe(202)->and($free->status())->toBe(202)
        ->and($taken->json())->toBe($free->json());

    // Adresse prise : rien de créé ni de modifié, le titulaire est prévenu. Adresse libre : compte et lien de vérification.
    expect(User::where('email', 'pris@exemple.test')->count())->toBe(1)
        ->and(Hash::check('ancien-mot-de-passe', $owner->fresh()->password))->toBeTrue();
    Notification::assertSentTo($owner, RegistrationAttempted::class);
    Notification::assertNotSentTo($owner, VerifyEmail::class);
    Notification::assertSentTo(User::where('email', 'libre@exemple.test')->sole(), VerifyEmail::class);
})->group('C7.c');

it('[C7.c] OWASP-F4 : le compte créé s\'utilise après confirmation de l\'adresse, avec son mot de passe', function () {
    config(['app.mode' => 'particulier']);
    fromSpa()->postJson('/api/register', ['first_name' => 'Camille', 'last_name' => 'Martin', 'email' => 'camille@exemple.test',
        'password' => 'un-mot-de-passe-solide', 'password_confirmation' => 'un-mot-de-passe-solide'])->assertAccepted();

    fromSpa()->postJson('/api/login', ['email' => 'camille@exemple.test', 'password' => 'un-mot-de-passe-solide'])
        ->assertOk()->assertJson(['email' => 'camille@exemple.test', 'email_verified' => false]);
})->group('C7.c');
