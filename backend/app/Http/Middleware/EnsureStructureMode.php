<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Routes propres au mode structure (dossiers d'usagers, mandats) : absentes (404) sinon.
 */
class EnsureStructureMode
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('app.mode') === 'structure', 404);

        return $next($request);
    }
}
