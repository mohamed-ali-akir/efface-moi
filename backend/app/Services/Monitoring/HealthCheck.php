<?php

namespace App\Services\Monitoring;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * État de l'instance pour /up : base de données joignable, planificateur et workers qui battent.
 */
class HealthCheck
{
    /**
     * @return array<string, string> composant => « ok » ou raison du problème (jamais de donnée personnelle)
     */
    public function run(): array
    {
        $checks = [];

        try {
            DB::connection()->getPdo();
            DB::select('select 1');
            $checks['database'] = 'ok';
        } catch (Throwable $e) {
            // La base est indispensable aux battements (cache en base) : inutile d'aller plus loin.
            return ['database' => 'unreachable'];
        }

        try {
            if (config('monitoring.expect_scheduler')) {
                $checks['scheduler'] = $this->freshness(Heartbeat::SCHEDULER);
            }
            if (config('queue.default') !== 'sync') {
                foreach ((array) config('monitoring.workers') as $queues) {
                    $checks['worker:'.$queues] = $this->freshness(Heartbeat::worker((string) $queues));
                }
            }
        } catch (Throwable) {
            $checks['cache'] = 'unreachable';
        }

        return $checks;
    }

    /** @param  array<string, string>  $checks */
    public static function healthy(array $checks): bool
    {
        return $checks !== [] && array_filter($checks, fn (string $state) => $state !== 'ok') === [];
    }

    private function freshness(string $name): string
    {
        $last = Heartbeat::last($name);
        if ($last === null) {
            return 'never';
        }
        $age = (int) $last->diffInSeconds(now(), true);

        return $age <= (int) config('monitoring.heartbeat_max_age_seconds') ? 'ok' : "stale ({$age} s)";
    }
}
