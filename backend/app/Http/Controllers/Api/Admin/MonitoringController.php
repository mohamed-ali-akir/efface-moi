<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\EventType;
use App\Models\RequestEvent;
use App\Services\Monitoring\HealthCheck;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Compteurs de supervision pour l'admin : envois et échecs récents, files en attente, jobs en échec,
 * état des battements. Uniquement des nombres : aucune donnée de demande ni d'usager.
 */
class MonitoringController
{
    public function __invoke(HealthCheck $health): JsonResponse
    {
        $since = now()->subDay();
        $sent = RequestEvent::query()->whereIn('type', [EventType::Sent, EventType::ReminderSent])->where('occurred_at', '>=', $since)->count();
        $failed = RequestEvent::query()->where('type', EventType::SendFailed)->where('occurred_at', '>=', $since)->count();

        /** @var array<string, int> $pending */
        $pending = Schema::hasTable('jobs')
            ? DB::table('jobs')->selectRaw('queue, count(*) as total')->groupBy('queue')->pluck('total', 'queue')->map(fn ($n) => (int) $n)->all()
            : [];

        $checks = $health->run();

        return response()->json([
            'last_24h' => ['sent' => $sent, 'send_failed' => $failed],
            'queue' => ['pending' => $pending, 'pending_total' => array_sum($pending)],
            'failed_jobs' => Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0,
            'health' => ['status' => HealthCheck::healthy($checks) ? 'ok' : 'down', 'checks' => $checks],
        ]);
    }
}
