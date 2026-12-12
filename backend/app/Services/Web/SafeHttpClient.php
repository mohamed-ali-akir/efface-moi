<?php

namespace App\Services\Web;

use GuzzleHttp\Exception\TransferException;
use GuzzleHttp\Handler\CurlHandler;
use GuzzleHttp\TransferStats;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\ResponseInterface;

/**
 * Une requête GET unique, sûre et bornée :
 *  - URL vérifiée par UrlGuard, connexion épinglée sur l'IP vérifiée ;
 *  - aucune redirection automatique (chaque étape est revérifiée par l'appelant) ;
 *  - délais courts et taille maximale de réponse.
 */
class SafeHttpClient
{
    public function __construct(private readonly UrlGuard $guard) {}

    /**
     * Avec $keepFirstBytes, une réponse plus grande n'est pas refusée : on garde ses premiers octets et
     * on coupe le téléchargement (robots.txt : la norme demande de lire au moins les 500 premiers Kio).
     *
     * @return array{status: int, content_type: string, location: string|null, body: string}
     *
     * @throws FetchException
     */
    public function get(string $url, string $accept, ?int $keepFirstBytes = null): array
    {
        try {
            $target = $this->guard->check($url);
        } catch (UnsafeUrlException) {
            throw new FetchException(FetchFailure::UnsafeUrl);
        }

        $truncate = $keepFirstBytes !== null;
        $maxBytes = $keepFirstBytes ?? (int) config('scanner.fetch.max_bytes');
        // Corps reçu (après décompression) : l'écriture échoue, et cURL s'arrête, dès que la limite est dépassée.
        $sink = new BoundedStream($maxBytes, keepFirstBytes: $truncate);
        $declaredTooLarge = false;
        // Statut et en-têtes, notés dès leur arrivée : ils servent encore si le corps est coupé en route.
        $head = null;
        // IP à laquelle cURL s'est réellement connecté : elle doit être celle que UrlGuard a vérifiée (OWASP-M1).
        $contactedIp = null;

        try {
            $response = Http::withHeaders([
                'User-Agent' => (string) config('scanner.fetch.user_agent'),
                'Accept' => $accept,
                'Accept-Language' => 'fr,en;q=0.5',
            ])
                // Toujours cURL : l'épinglage de l'IP (CURLOPT_RESOLVE) n'existe que là. Sans cURL, la requête
                // échoue au lieu de partir sans épinglage. Pas d'option "stream" : avec elle, Guzzle passe par
                // son autre moteur (StreamHandler), qui refuse les options cURL, et toute lecture échouait.
                ->setHandler(new CurlHandler)
                ->connectTimeout((float) config('scanner.fetch.connect_timeout'))
                ->timeout((float) config('scanner.fetch.timeout'))
                ->withOptions([
                    'allow_redirects' => false,
                    'curl' => [CURLOPT_RESOLVE => [$target->curlResolveEntry()]],
                    // Un proxy (variables HTTPS_PROXY…) résoudrait le nom lui-même : l'épinglage ne servirait plus.
                    'proxy' => ['no' => ['*']],
                    'sink' => $sink,
                    'on_stats' => function (TransferStats $stats) use (&$contactedIp): void {
                        $ip = $stats->getHandlerStats()['primary_ip'] ?? null;
                        $contactedIp = is_string($ip) && $ip !== '' ? $ip : $contactedIp;
                    },
                    'on_headers' => function (ResponseInterface $response) use (&$head): void {
                        $head = $response;
                    },
                    // Taille annoncée (Content-Length) ou octets déjà reçus trop grands : on coupe tout de suite.
                    // En lecture partielle, seuls les octets reçus comptent (la taille annoncée n'empêche pas
                    // de lire le début), avec la limite générale : le flux borné aura coupé bien avant.
                    'progress' => function (int $downloadTotal, int $downloaded) use ($maxBytes, $truncate, &$declaredTooLarge): bool {
                        return $declaredTooLarge = $truncate
                            ? $downloaded > (int) config('scanner.fetch.max_bytes')
                            : $downloadTotal > $maxBytes || $downloaded > $maxBytes;
                    },
                ])
                ->get($target->url);
        } catch (ConnectionException|RequestException|TransferException) {
            $this->assertPinned($target, $contactedIp);
            // Lecture partielle : le flux borné a gardé le début du corps puis arrêté cURL, voulu.
            if ($truncate && $sink->exceeded() && ! $declaredTooLarge && $head instanceof ResponseInterface) {
                return $this->result($head, (string) $sink);
            }
            // Transfert coupé par une des deux limites ci-dessus, ou erreur réseau (DNS, délai, connexion refusée…).
            if ($declaredTooLarge || $sink->exceeded()) {
                throw new FetchException(FetchFailure::TooLarge);
            }
            throw new FetchException(FetchFailure::Unreachable);
        }

        $this->assertPinned($target, $contactedIp);
        $body = $response->body();

        // Réponses simulées en test, qui ne passent pas par cURL ni par le flux borné.
        if ($truncate) {
            return $this->result($response->toPsrResponse(), substr($body, 0, $maxBytes));
        }
        if ((int) $response->header('Content-Length') > $maxBytes || strlen($body) > $maxBytes) {
            throw new FetchException(FetchFailure::TooLarge, $response->status());
        }

        return $this->result($response->toPsrResponse(), $body);
    }

    /**
     * Défense en profondeur : si cURL ne s'est pas connecté à l'IP vérifiée (épinglage contourné par une
     * divergence d'analyse du nom d'hôte), la réponse est jetée. Sans statistiques (réponse simulée en test),
     * rien à comparer.
     *
     * @throws FetchException
     */
    private function assertPinned(GuardedUrl $target, ?string $contactedIp): void
    {
        if ($contactedIp !== null && inet_pton(trim($contactedIp, '[]')) !== inet_pton($target->ip)) {
            throw new FetchException(FetchFailure::UnsafeUrl);
        }
    }

    /**
     * @return array{status: int, content_type: string, location: string|null, body: string}
     */
    private function result(ResponseInterface $response, string $body): array
    {
        $location = $response->getHeaderLine('Location');

        return [
            'status' => $response->getStatusCode(),
            'content_type' => strtolower($response->getHeaderLine('Content-Type')),
            'location' => $location !== '' ? $location : null,
            'body' => $body,
        ];
    }
}
