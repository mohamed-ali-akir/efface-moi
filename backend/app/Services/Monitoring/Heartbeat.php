<?php

namespace App\Services\Monitoring;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Battements du planificateur et des workers, gardés dans le cache (horodatage du dernier passage).
 * /up compare leur âge à monitoring.heartbeat_max_age_seconds.
 */
class Heartbeat
{
    public const SCHEDULER = 'scheduler';

    /** Un worker ne réécrit son battement qu'après ce délai (il boucle toutes les 3 s). */
    private const WORKER_WRITE_EVERY = 30;

    /** @var array<string, int> dernier battement écrit par ce processus, par clé */
    private static array $written = [];

    public static function beat(string $name): void
    {
        Cache::forever(self::key($name), now()->getTimestamp());
        self::$written[$name] = now()->getTimestamp();
    }

    /** Appelé à chaque tour de boucle du worker : n'écrit qu'une fois toutes les 30 s. */
    public static function workerLoop(string $queues): void
    {
        $name = self::worker($queues);
        if (now()->getTimestamp() - (self::$written[$name] ?? 0) >= self::WORKER_WRITE_EVERY) {
            self::beat($name);
        }
    }

    public static function worker(string $queues): string
    {
        return 'worker:'.$queues;
    }

    public static function last(string $name): ?Carbon
    {
        $timestamp = Cache::get(self::key($name));

        return is_int($timestamp) ? Carbon::createFromTimestamp($timestamp) : null;
    }

    /** Vide la mémoire du processus (tests). */
    public static function flush(): void
    {
        self::$written = [];
    }

    private static function key(string $name): string
    {
        return 'heartbeat:'.$name;
    }
}
