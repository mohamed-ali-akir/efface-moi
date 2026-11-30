<?php

namespace App\Services\Web;

use GuzzleHttp\Exception\TransferException;
use GuzzleHttp\Handler\CurlHandler;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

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
     * @return array{status: int, content_type: string, location: string|null, body: string}
     *
     * @throws FetchException
     */
    public function get(string $url, string $accept): array
    {
        try {
            $target = $this->guard->check($url);
        } catch (UnsafeUrlException) {
            throw new FetchException(FetchFailure::UnsafeUrl);
        }

        $maxBytes = (int) config('scanner.fetch.max_bytes');
        // Corps reçu (après décompression) : l'écriture échoue, et cURL s'arrête, dès que la limite est dépassée.
        $sink = new BoundedStream($maxBytes);
        $declaredTooLarge = false;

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
                    // Taille annoncée (Content-Length) ou octets déjà reçus trop grands : on coupe tout de suite.
                    'progress' => function (int $downloadTotal, int $downloaded) use ($maxBytes, &$declaredTooLarge): bool {
                        return $declaredTooLarge = $downloadTotal > $maxBytes || $downloaded > $maxBytes;
                    },
                ])
                ->get($target->url);
        } catch (ConnectionException|RequestException|TransferException) {
            // Transfert coupé par une des deux limites ci-dessus, ou erreur réseau (DNS, délai, connexion refusée…).
            if ($declaredTooLarge || $sink->exceeded()) {
                throw new FetchException(FetchFailure::TooLarge);
            }
            throw new FetchException(FetchFailure::Unreachable);
        }

        // Taille annoncée trop grande (réponses simulées en test, qui ne passent pas par cURL).
        if ((int) $response->header('Content-Length') > $maxBytes) {
            throw new FetchException(FetchFailure::TooLarge, $response->status());
        }

        $body = $response->body();
        if (strlen($body) > $maxBytes) {
            throw new FetchException(FetchFailure::TooLarge, $response->status());
        }

        $location = $response->header('Location');

        return [
            'status' => $response->status(),
            'content_type' => strtolower($response->header('Content-Type')),
            'location' => $location !== '' ? $location : null,
            'body' => $body,
        ];
    }
}
