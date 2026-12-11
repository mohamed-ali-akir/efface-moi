<?php

namespace App\Http\Controllers;

use App\Services\Monitoring\HealthCheck;
use Illuminate\Http\JsonResponse;

/**
 * GET /up, pour la sonde de l'hébergeur ou d'un service de supervision : 200 si tout va bien, 503 sinon.
 * Hors du groupe « web » : sans session ni cookie, donc lisible même quand la base ne répond plus.
 */
class HealthController
{
    public function __invoke(HealthCheck $health): JsonResponse
    {
        $checks = $health->run();
        $healthy = HealthCheck::healthy($checks);

        return response()->json(['status' => $healthy ? 'ok' : 'down', 'checks' => $checks], $healthy ? 200 : 503)
            ->header('Cache-Control', 'no-store');
    }
}
