<?php

use App\Models\User;
use App\Notifications\JobFailedAlert;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\Notification;

it('n\'envoie pas de nouvelle alerte e-mail JobFailedAlert quand le job JobFailedAlert lui-même échoue', function () {
    Notification::fake();
    config([
        'monitoring.webhook_url' => null,
        'monitoring.alert_cooldown_minutes' => 60,
    ]);

    $admin = User::factory()->admin()->create(['email_verified_at' => now()]);

    $payload = json_encode([
        'displayName' => JobFailedAlert::class,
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

    event(new JobFailed('database', $job, new RuntimeException('Serveur SMTP injoignable')));

    Notification::assertNotSentTo($admin, JobFailedAlert::class);
});
