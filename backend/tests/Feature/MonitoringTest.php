<?php

use App\Enums\EventType;
use App\Enums\FindingSource;
use App\Enums\ScanTrigger;
use App\Jobs\SendErasureRequestJob;
use App\Models\ErasureRequest;
use App\Models\User;
use App\Notifications\JobFailedAlert;
use App\Notifications\ScannerSourceDown;
use App\Services\Identity\Identity;
use App\Services\Monitoring\Heartbeat;
use App\Services\Scanner\FindingRecorder;
use App\Services\Scanner\Scanner;
use App\Services\Scanner\Sources\ScanSource;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

/*
 * Alertes aux admins (job en échec, source du scanner en panne) par e-mail et webhook optionnel,
 * et compteurs de supervision pour l'admin.
 */

beforeEach(function () {
    Heartbeat::flush();
    config(['monitoring.webhook_url' => null, 'monitoring.alert_cooldown_minutes' => 60]);
});

/** Simule l'échec définitif d'un job, comme le fait le worker après le dernier essai. */
function failJob(string $jobClass, string $queue = 'mail'): void
{
    $payload = json_encode(['displayName' => $jobClass, 'job' => 'Illuminate\\Queue\\CallQueuedHandler@call', 'data' => []]);
    // Job lu dans la table « jobs » par un worker : il connaît sa file (SyncJob répond toujours « sync »).
    $job = new class(app(), (string) $payload, 'database', $queue) extends SyncJob
    {
        public function getQueue()
        {
            return $this->queue;
        }
    };
    event(new JobFailed('database', $job, new RuntimeException('Erreur pour dpo@organisme.test')));
}

function failingScannerSource(): ScanSource
{
    return new class implements ScanSource
    {
        public function key(): FindingSource
        {
            return FindingSource::WebSearch;
        }

        public function scan(Identity $identity): array
        {
            throw new RuntimeException('panne');
        }
    };
}

it('[D1.b] un job en échec alerte les admins opérationnels par e-mail, une fois par heure et par job', function () {
    Notification::fake();
    $admin = User::factory()->admin()->create(['email_verified_at' => now()]);
    $inactive = User::factory()->admin()->create(['email_verified_at' => now(), 'deactivated_at' => now()]);
    $agent = User::factory()->create(['email_verified_at' => now()]);

    failJob(SendErasureRequestJob::class);
    failJob(SendErasureRequestJob::class);

    Notification::assertSentToTimes($admin, JobFailedAlert::class, 1);
    Notification::assertSentTo($admin, JobFailedAlert::class, fn (JobFailedAlert $n) => $n->job === 'SendErasureRequestJob'
        && $n->failedQueue === 'mail' && $n->error === 'RuntimeException');
    Notification::assertNotSentTo([$inactive, $agent], JobFailedAlert::class);

    // Le message de l'exception (qui peut contenir une adresse) n'est jamais repris.
    $mail = (new JobFailedAlert('SendErasureRequestJob', 'mail', 'RuntimeException'))->toMail($admin);
    expect(implode(' ', [$mail->subject, ...$mail->introLines]))->not->toContain('@');

    // Une heure plus tard, un nouvel échec est de nouveau signalé.
    $this->travel(61)->minutes();
    failJob(SendErasureRequestJob::class);
    Notification::assertSentToTimes($admin, JobFailedAlert::class, 2);
})->group('D1.b');

it('[D1.b] avec MONITORING_WEBHOOK_URL, l\'alerte part aussi en JSON vers le webhook, sans donnée personnelle', function () {
    Notification::fake();
    Http::fake(['https://hooks.exemple.test/*' => Http::response('ok')]);
    config(['monitoring.webhook_url' => 'https://hooks.exemple.test/alerte']);
    User::factory()->admin()->create(['email_verified_at' => now()]);

    failJob(SendErasureRequestJob::class, 'mail');

    Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://hooks.exemple.test/alerte'
        && $r['type'] === 'job_failed'
        && $r['context'] === ['job' => 'SendErasureRequestJob', 'queue' => 'mail', 'error' => 'RuntimeException']
        && ! str_contains($r->body(), 'dpo@organisme.test'));
})->group('D1.b');

it('[D1.b] une source du scanner en panne alerte aussi par le webhook ; un webhook en panne ne bloque rien', function () {
    Notification::fake();
    Http::fake(['https://hooks.exemple.test/*' => Http::response('erreur', 500)]);
    config(['monitoring.webhook_url' => 'https://hooks.exemple.test/alerte']);
    $admin = User::factory()->admin()->create(['email_verified_at' => now()]);
    $agent = User::factory()->create(['email_verified_at' => now()]);

    foreach (range(1, 3) as $i) {
        $scan = $agent->scans()->create(['trigger' => ScanTrigger::Manual]);
        (new Scanner([failingScannerSource()], app(FindingRecorder::class)))->run($scan);
    }

    Notification::assertSentTo($admin, ScannerSourceDown::class);
    Http::assertSent(fn (HttpRequest $r) => $r['type'] === 'scanner_source_down'
        && $r['context'] === ['source' => 'web_search', 'failures' => 3, 'error' => 'RuntimeException']);
})->group('D1.b');

it('[D1.c] expose à l\'admin les envois, les échecs, la file en attente et les jobs en échec', function () {
    $this->freezeTime();
    $admin = User::factory()->admin()->create(['email_verified_at' => now()]);
    $request = ErasureRequest::factory()->create();
    $request->recordEvent(EventType::Sent, ['channel' => 'smtp']);
    $request->recordEvent(EventType::ReminderSent, ['channel' => 'smtp']);
    $request->recordEvent(EventType::SendFailed, ['reason' => 'smtp_error']);
    $old = ErasureRequest::factory()->create();
    $old->events()->create(['type' => EventType::Sent, 'payload' => [], 'occurred_at' => now()->subDays(2)]);
    foreach (['mail', 'mail', 'scans'] as $queue) {
        DB::table('jobs')->insert(['queue' => $queue, 'payload' => '{}', 'attempts' => 0, 'available_at' => now()->getTimestamp(), 'created_at' => now()->getTimestamp()]);
    }
    DB::table('failed_jobs')->insert(['uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'mail', 'payload' => '{}', 'exception' => 'x', 'failed_at' => now()]);

    $this->actingAs($admin)->getJson('/api/admin/monitoring')->assertOk()
        ->assertJsonPath('last_24h', ['sent' => 2, 'send_failed' => 1])
        ->assertJsonPath('queue.pending', ['mail' => 2, 'scans' => 1])
        ->assertJsonPath('queue.pending_total', 3)
        ->assertJsonPath('failed_jobs', 1)
        ->assertJsonStructure(['health' => ['status', 'checks' => ['database']]]);
})->group('D1.c');

it('[D1.c] les compteurs sont réservés aux admins', function () {
    $agent = User::factory()->create(['email_verified_at' => now()]);

    $this->actingAs($agent)->getJson('/api/admin/monitoring')->assertForbidden();
})->group('D1.c');

it('[D1.c] les compteurs ne sont pas lisibles sans connexion', function () {
    $this->getJson('/api/admin/monitoring')->assertUnauthorized();
})->group('D1.c');
