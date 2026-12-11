<?php

use App\Jobs\SendErasureRequestJob;
use App\Models\User;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

it('n\'envoie aucune requête HTTP vers le webhook de supervision quand APP_DEMO=true', function () {
    Notification::fake();
    Http::fake(['https://hooks.exemple.test/*' => Http::response('ok')]);
    config([
        'app.demo' => true,
        'monitoring.webhook_url' => 'https://hooks.exemple.test/alerte',
        'monitoring.alert_cooldown_minutes' => 60,
    ]);

    User::factory()->admin()->create(['email_verified_at' => now()]);

    $payload = json_encode([
        'displayName' => SendErasureRequestJob::class,
        'job' => 'Illuminate\\Queue\\CallQueuedHandler@call',
        'data' => [],
    ]);
    $job = new class(app(), (string) $payload, 'database', 'mail') extends SyncJob
    {
        public function getQueue()
        {
            return $this->queue;
        }
    };

    event(new JobFailed('database', $job, new RuntimeException('Erreur simulée')));

    Http::assertNothingSent();
});
