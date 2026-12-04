<?php

namespace App\Services\Search;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

/**
 * SearXNG : métamoteur libre et gratuit, hébergé sur notre serveur (Docker), qui interroge
 * DuckDuckGo, Qwant, Mojeek… L'API JSON doit être activée dans sa configuration (formats: json).
 * L'URL est fixée par l'administrateur (SEARXNG_URL) : c'est un service interne de confiance,
 * elle ne passe donc pas par UrlGuard.
 */
class SearxngSearchProvider implements SearchProvider
{
    /** Même limite que l'URL d'une demande (erasure_requests.url, StoreErasureRequestRequest). */
    public const MAX_URL_LENGTH = 2048;

    public function __construct(private readonly ?string $baseUrl) {}

    public function isAvailable(): bool
    {
        return $this->baseUrl !== null && $this->baseUrl !== '';
    }

    public function search(string $query, int $limit): array
    {
        if (! $this->isAvailable()) {
            throw new SearchUnavailableException('SearXNG non configuré.');
        }

        try {
            $response = Http::acceptJson()
                ->timeout((float) config('scanner.search.timeout'))
                // Deux nouveaux essais espacés en cas d'erreur réseau ou serveur, pas en cas d'erreur 4xx.
                ->retry([500, 1500], when: fn ($e) => $e instanceof ConnectionException
                    || ($e instanceof RequestException && $e->response->serverError()), throw: false)
                ->get(rtrim((string) $this->baseUrl, '/').'/search', [
                    'q' => $query,
                    'format' => 'json',
                    'language' => 'fr',
                    'safesearch' => 0,
                ]);
        } catch (ConnectionException) {
            throw new SearchUnavailableException('SearXNG injoignable.');
        }

        if ($response->failed()) {
            throw new SearchUnavailableException('SearXNG a répondu HTTP '.$response->status().'.');
        }

        $items = $response->json('results');
        if (! is_array($items)) {
            throw new SearchUnavailableException('Réponse SearXNG illisible.');
        }

        $results = [];
        foreach ($items as $item) {
            if (! is_array($item) || ! isset($item['url']) || ! is_string($item['url'])) {
                continue;
            }
            // Les résultats viennent de pages web quelconques : un lien "javascript:" ou "data:" finirait
            // dans un href du front. Seules les adresses http(s) sont gardées.
            $scheme = strtolower((string) parse_url($item['url'], PHP_URL_SCHEME));
            if (! in_array($scheme, ['http', 'https'], true)) {
                continue;
            }
            // Un résultat confirmé devient une demande, dont l'URL est limitée à 2048 caractères (colonne et
            // formulaire) : une adresse plus longue ferait échouer sa création sous MySQL.
            if (strlen($item['url']) > self::MAX_URL_LENGTH) {
                continue;
            }
            $results[] = new SearchResult(
                $item['url'],
                is_string($item['title'] ?? null) ? $item['title'] : '',
                is_string($item['content'] ?? null) ? $item['content'] : '',
            );
            if (count($results) >= $limit) {
                break;
            }
        }

        return $results;
    }
}
