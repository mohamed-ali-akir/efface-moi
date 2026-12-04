<?php

use App\Services\Web\FetchException;
use App\Services\Web\FetchFailure;
use App\Services\Web\GuardedUrl;
use App\Services\Web\RobotsPolicy;
use App\Services\Web\SafeHttpClient;
use App\Services\Web\UrlGuard;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Process\Process;

/*
 * SafeHttpClient avec de VRAIES requêtes cURL, vers un petit serveur "php -S" lancé pour l'occasion.
 *
 * Les autres tests passent par Http::fake, qui court-circuite Guzzle : ils n'avaient pas vu que la
 * combinaison des options "stream" et "curl" faisait échouer toutes les lectures réelles.
 *
 * Le nom d'hôte utilisé n'existe dans aucun DNS : la requête n'aboutit que si la connexion est bien
 * épinglée sur l'IP vérifiée (CURLOPT_RESOLVE), ici 127.0.0.1.
 */

/** Client dont le garde accepte tout et épingle le nom $host sur 127.0.0.1:$port (le vrai UrlGuard refuserait 127.0.0.1). */
function pinnedClient(string $host, int $port): SafeHttpClient
{
    $guard = new class($host, $port) extends UrlGuard
    {
        public function __construct(private readonly string $pinnedHost, private readonly int $pinnedPort) {}

        public function check(string $url): GuardedUrl
        {
            return new GuardedUrl($url, 'http', $this->pinnedHost, $this->pinnedPort, '127.0.0.1');
        }
    };

    return new SafeHttpClient($guard);
}

function freeLocalPort(): int
{
    $socket = stream_socket_server('tcp://127.0.0.1:0');
    $port = (int) substr(strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
    fclose($socket);

    return $port;
}

/** Un seul serveur pour tout le fichier : port libre, nom d'hôte inventé. */
function localServer(): object
{
    static $server = null;
    if ($server !== null) {
        return $server;
    }

    $port = freeLocalPort();
    $process = new Process([PHP_BINARY, '-S', '127.0.0.1:'.$port, __DIR__.'/../Support/serveur-local.php']);
    // Limite de 30 s pendant le démarrage seulement : sans elle (timeout null), un serveur muet
    // bloquait toute la suite de tests au lieu d'échouer.
    $process->setTimeout(30);
    $process->start();
    // "php -S" écrit "Development Server (...) started" quand il écoute (30 s au plus, Windows peut être lent).
    $process->waitUntil(fn (string $type, string $output) => str_contains($process->getErrorOutput().$process->getOutput(), 'started'));
    // Démarré : il doit ensuite vivre jusqu'à la fin du fichier, quelle que soit sa durée.
    $process->setTimeout(null);
    register_shutdown_function(fn () => $process->stop(0));

    return $server = (object) [
        'port' => $port,
        'host' => 'efface-moi-'.bin2hex(random_bytes(4)).'.test',
        'process' => $process,
    ];
}

beforeEach(function () {
    // Requêtes réelles autorisées pour ce fichier seulement, et uniquement vers 127.0.0.1.
    Http::preventStrayRequests(false);

    $server = localServer();
    expect($server->process->isRunning())->toBeTrue();
    $this->port = $server->port;
    $this->host = $server->host;
});

function fetchFailureFrom(SafeHttpClient $client, string $url): FetchFailure
{
    try {
        $client->get($url, 'text/html');
    } catch (FetchException $e) {
        return $e->failure;
    }
    throw new RuntimeException('Aucune erreur levée.');
}

it('lit une vraie page en se connectant à l\'IP épinglée, pas à celle du DNS', function () {
    // Sans épinglage, ce nom ne mènerait nulle part.
    expect(gethostbyname($this->host))->toBe($this->host);

    $response = pinnedClient($this->host, $this->port)->get("http://{$this->host}:{$this->port}/page", 'text/html');

    expect($response['status'])->toBe(200)
        ->and($response['content_type'])->toContain('text/html')
        ->and($response['body'])->toContain('Page locale')
        // Le serveur a reçu le nom d'hôte d'origine (en-tête Host), pas l'IP.
        ->and($response['body'])->toContain("Hôte demandé : {$this->host}:{$this->port}");
});

it('ne suit pas les redirections elle-même (chacune est revérifiée par l\'appelant)', function () {
    $response = pinnedClient($this->host, $this->port)->get("http://{$this->host}:{$this->port}/redirection", 'text/html');

    expect($response['status'])->toBe(302)->and($response['location'])->toBe('/page');
});

it('coupe une vraie réponse trop grosse', function (string $path) {
    config(['scanner.fetch.max_bytes' => 1000]);

    expect(fetchFailureFrom(pinnedClient($this->host, $this->port), "http://{$this->host}:{$this->port}{$path}"))
        ->toBe(FetchFailure::TooLarge);
})->with([
    'sans Content-Length' => '/sans-longueur',
    'Content-Length énorme' => '/longueur-annoncee',
    'bombe gzip (petite compressée, énorme décompressée)' => '/bombe-gzip',
]);

it('traduit une vraie erreur de connexion en page injoignable', function () {
    $closedPort = freeLocalPort();

    expect(fetchFailureFrom(pinnedClient($this->host, $closedPort), "http://{$this->host}:{$closedPort}/page"))
        ->toBe(FetchFailure::Unreachable);
});

/** Politique robots.txt dont le client épingle tout nom d'hôte sur le serveur local (vraies requêtes cURL). */
function localRobotsPolicy(int $port): RobotsPolicy
{
    $guard = new class($port) extends UrlGuard
    {
        public function __construct(private readonly int $pinnedPort) {}

        public function check(string $url): GuardedUrl
        {
            return new GuardedUrl($url, 'http', (string) parse_url($url, PHP_URL_HOST), $this->pinnedPort, '127.0.0.1');
        }
    };

    return new RobotsPolicy(new SafeHttpClient($guard));
}

/** Site du serveur local : son nom d'hôte choisit le comportement de /robots.txt (tests/Support/serveur-local.php). */
function robotsSite(string $kind, int $port): string
{
    return "http://{$kind}-".bin2hex(random_bytes(4)).".test:{$port}";
}

describe('robots.txt lu sur un vrai serveur', function () {
    it('suit jusqu\'à 5 redirections et applique les règles trouvées', function (int $redirects) {
        $site = robotsSite("sauts{$redirects}", $this->port);
        $policy = localRobotsPolicy($this->port);

        expect($policy->allows("{$site}/prive/page"))->toBeFalse()
            ->and($policy->allows("{$site}/public"))->toBeTrue();
    })->with([0, 1, 5]);

    it('s\'abstient au-delà de 5 redirections', function () {
        $site = robotsSite('sauts6', $this->port);

        expect(localRobotsPolicy($this->port)->allows("{$site}/public"))->toBeFalse();
    });

    it('lit les 500 premiers Kio d\'un robots.txt trop grand au lieu de tout permettre', function (string $kind) {
        $site = robotsSite($kind, $this->port);
        $policy = localRobotsPolicy($this->port);

        expect($policy->allows("{$site}/debut/page"))->toBeFalse()
            // Règle placée après les 500 premiers Kio : pas lue.
            ->and($policy->allows("{$site}/fin/page"))->toBeTrue()
            ->and($policy->allows("{$site}/autre"))->toBeTrue();
    })->with(['brut' => 'gros', 'compressé (gzip)' => 'grosgzip']);
});
