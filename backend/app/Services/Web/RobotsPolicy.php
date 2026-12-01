<?php

namespace App\Services\Web;

use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

/**
 * Respect de robots.txt : on ne lit pas une page qu'un site interdit aux robots.
 * Le fichier est mis en cache par site (24 h, ou 1 h après une erreur).
 */
class RobotsPolicy
{
    public function __construct(private readonly SafeHttpClient $http) {}

    public function allows(string $url): bool
    {
        $parts = parse_url($url);
        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            return false;
        }
        $origin = strtolower($parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : ''));

        return $this->rulesFor($origin)->allows($url);
    }

    private function rulesFor(string $origin): RobotsTxt
    {
        $key = 'robots:'.hash('sha256', $origin);
        /** @var array{status: string, content: string}|null $cached */
        $cached = Cache::get($key);

        if ($cached === null) {
            $cached = $this->download($origin);
            $ttl = $cached['status'] === 'ok' || $cached['status'] === 'none'
                ? (int) config('scanner.fetch.robots_cache_seconds')
                : (int) config('scanner.fetch.robots_error_cache_seconds');
            Cache::put($key, $cached, $ttl);
        }

        return match ($cached['status']) {
            'ok' => RobotsTxt::parse($cached['content'], (string) config('scanner.fetch.robots_token')),
            'none' => RobotsTxt::allowAll(),
            default => RobotsTxt::disallowAll(),
        };
    }

    /**
     * Conventions de la norme (RFC 9309) :
     *  - pas de robots.txt (4xx) = tout est permis ;
     *  - serveur en erreur (5xx), injoignable, ou trop de redirections = on s'abstient par prudence ;
     *  - les redirections sont suivies (5 au moins), même vers un autre site, et chaque étape passe par
     *    les mêmes protections que la lecture d'une page (SafeHttpClient : SSRF, IP épinglée, délais) ;
     *  - un fichier trop grand est lu sur ses premiers 500 Kio au lieu d'être ignoré.
     *
     * @return array{status: string, content: string}
     */
    private function download(string $origin): array
    {
        $url = $origin.'/robots.txt';
        $maxRedirects = (int) config('scanner.fetch.robots_max_redirects');
        $maxBytes = (int) config('scanner.fetch.robots_max_bytes');

        for ($hop = 0; $hop <= $maxRedirects; $hop++) {
            try {
                $response = $this->http->get($url, 'text/plain', $maxBytes);
            } catch (FetchException) {
                return ['status' => 'error', 'content' => ''];
            }

            $status = $response['status'];
            if ($status >= 300 && $status < 400 && $response['location'] !== null) {
                try {
                    // Location peut être relative : on la résout par rapport à l'URL demandée.
                    $url = (string) UriResolver::resolve(new Uri($url), new Uri($response['location']));
                } catch (InvalidArgumentException) {
                    return ['status' => 'error', 'content' => ''];
                }

                continue;
            }

            return match (true) {
                $status >= 200 && $status < 300 => ['status' => 'ok', 'content' => $response['body']],
                $status >= 400 && $status < 500 => ['status' => 'none', 'content' => ''],
                default => ['status' => 'error', 'content' => ''],
            };
        }

        return ['status' => 'error', 'content' => ''];
    }
}
