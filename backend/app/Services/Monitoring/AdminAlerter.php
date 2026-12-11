<?php

namespace App\Services\Monitoring;

use App\Models\User;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification as Notifier;
use Throwable;

/**
 * Prévient les admins opérationnels d'une panne : e-mail (file « mail »), et webhook si MONITORING_WEBHOOK_URL
 * est renseignée. Le contexte ne contient jamais de donnée personnelle : noms de jobs, de sources, de classes.
 * En démo (APP_DEMO=true), rien ne sort : ni e-mail (bloqué par AppServiceProvider) ni webhook.
 */
class AdminAlerter
{
    /**
     * @param  string  $type  identifiant stable de l'alerte (« job_failed », « scanner_source_down »…)
     * @param  array<string, scalar>  $context
     * @param  Notification|null  $mail  null : webhook seulement (l'e-mail aux admins est justement ce qui a échoué)
     * @param  string|null  $dedupKey  même clé = une seule alerte par délai monitoring.alert_cooldown_minutes
     * @return bool false si l'alerte a été retenue (déjà envoyée récemment)
     */
    public function alert(string $type, array $context, ?Notification $mail, ?string $dedupKey = null): bool
    {
        if ($dedupKey !== null
            && ! Cache::add('alert:'.$type.':'.$dedupKey, true, now()->addMinutes((int) config('monitoring.alert_cooldown_minutes')))) {
            return false;
        }

        if ($mail !== null) {
            Notifier::send(User::operationalAdmins()->get(), $mail);
        }

        $url = config('monitoring.webhook_url');
        if (is_string($url) && $url !== '' && ! config('app.demo')) {
            try {
                Http::timeout(5)->post($url, [
                    'app' => config('app.name'),
                    'instance' => config('app.url'),
                    'type' => $type,
                    'context' => $context,
                    'at' => now()->toIso8601String(),
                ])->throw();
            } catch (Throwable $e) {
                // Le webhook est un complément : son échec ne doit pas bloquer l'e-mail ni le job en cours.
                Log::warning('Webhook de supervision en échec', ['type' => $type, 'error' => $e::class]);
            }
        }

        return true;
    }
}
