<?php

namespace App\Http\Middleware;

use App\Services\SecurityLog;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Journalise chaque refus 403 et chaque blocage par limiteur (429), d'où qu'ils viennent
 * (policy, middleware, abort). Placé en tête des groupes api et web.
 */
class LogSecurityResponses
{
    public function __construct(private readonly SecurityLog $log) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $type = match ($response->getStatusCode()) {
            403 => SecurityLog::FORBIDDEN,
            429 => SecurityLog::THROTTLED,
            default => null,
        };
        if ($type !== null) {
            // Gabarit de la route (« api/requests/{erasureRequest} ») plutôt que l'URL : pas de jeton ni de paramètre.
            $this->log->record($type, $request->user(), null, [
                'method' => $request->method(),
                'route' => $request->route()?->uri() ?? 'inconnue',
            ]);
        }

        return $response;
    }
}
