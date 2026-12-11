<?php

use App\Jobs\RunScanJob;
use App\Jobs\SendErasureRequestJob;
use App\Jobs\VerifyErasureJob;
use App\Models\ErasureRequest;
use App\Models\Invitation;
use App\Models\User;
use App\Notifications\DeadlinePassed;
use App\Notifications\ErasureStillPresent;
use App\Notifications\InvitationSent;
use App\Notifications\ReceptionDateMissing;
use App\Notifications\ResetPassword;
use App\Notifications\ScanCompleted;
use App\Notifications\VerifyEmail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

/*
 * Invariant de la file d'attente : un job qui dure plus longtemps que "retry_after" est considéré
 * comme perdu et relancé par un autre worker (scan lancé deux fois, e-mail envoyé deux fois).
 * Ce test casse si quelqu'un allonge un job sans ajuster la configuration.
 */
it('laisse à chaque job le temps de finir avant d\'être considéré comme perdu', function (string $job) {
    $timeout = (new ReflectionClass($job))->getDefaultProperties()['timeout'] ?? 60;

    expect(config('queue.connections.database.retry_after'))->toBeGreaterThan($timeout);
})->with([RunScanJob::class, VerifyErasureJob::class, SendErasureRequestJob::class]);

/*
 * Comme MAIL_SENDER et GOOGLE_*, le moteur de recherche est forcé par phpunit.xml : un .env local
 * (ou une variable du shell) réglé sur SearXNG ne doit pas faire appeler un vrai moteur par les tests.
 */
it('n\'utilise jamais de vrai moteur de recherche pendant les tests', function () {
    expect(config('scanner.search.provider'))->toBe('none')
        ->and(config('scanner.search.searxng_url'))->toBeEmpty();
});

/*
 * Files séparées : « mail » (lettres, e-mails du compte, alertes), « scans » (recherches, vérifications
 * d'effacement, longues), « default » (le reste). Deux workers, voir deploy/.
 */

uses(RefreshDatabase::class);

it('[B1.a] range les jobs sur les files mail et scans, le reste sur default', function () {
    Queue::fake();
    $user = User::factory()->create(['email_verified_at' => now()]);
    $request = ErasureRequest::factory()->for($user)->create();
    $scan = $user->scans()->create(['trigger' => 'manual']);

    SendErasureRequestJob::dispatch($request);
    RunScanJob::dispatch($scan);
    VerifyErasureJob::dispatch($request);

    Queue::assertPushedOn('mail', SendErasureRequestJob::class);
    Queue::assertPushedOn('scans', RunScanJob::class);
    Queue::assertPushedOn('scans', VerifyErasureJob::class);

    // Un job sans file désignée part sur « default », traité par le worker des e-mails après eux.
    expect(config('queue.connections.database.queue'))->toBe('default');
})->group('B1.a');

it('[B1.b] envoie les e-mails du compte et les alertes sur la file mail', function (string $class) {
    $user = User::factory()->create();
    $request = ErasureRequest::factory()->for($user)->create();
    $invitation = new Invitation;

    $notification = match ($class) {
        VerifyEmail::class => new VerifyEmail,
        ResetPassword::class => new ResetPassword('jeton'),
        InvitationSent::class => new InvitationSent($invitation, 'https://exemple.test/invitations/x'),
        ScanCompleted::class => new ScanCompleted($user->scans()->create(['trigger' => 'manual'])),
        default => new $class($request),
    };

    expect($notification)->toBeInstanceOf(ShouldQueue::class)
        ->and($notification->queue)->toBe('mail');
})->with([
    VerifyEmail::class, ResetPassword::class, InvitationSent::class, DeadlinePassed::class,
    ErasureStillPresent::class, ReceptionDateMissing::class, ScanCompleted::class,
])->group('B1.b');

it('[B1.b] met réellement l\'e-mail de vérification et le lien d\'invitation en file mail', function () {
    Queue::fake();
    $user = User::factory()->unverified()->create();

    $user->sendEmailVerificationNotification();
    Notification::route('mail', 'futur.agent@asso.test')->notify(new InvitationSent(new Invitation, 'https://exemple.test/invitations/x'));

    Queue::assertPushedOn('mail', SendQueuedNotifications::class);
    expect(Queue::pushed(SendQueuedNotifications::class))->toHaveCount(2);
})->group('B1.b');

it('[B1.c] étale les scans planifiés au lieu de les lancer tous au même instant', function () {
    Queue::fake();
    config(['scanner.scan.scheduled_spacing_seconds' => 120]);
    $this->freezeTime();
    foreach (range(1, 3) as $i) {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->profile->forceFill(['auto_scan' => true])->save();
    }

    $this->artisan('scans:run-scheduled')->assertSuccessful();

    $delays = collect(Queue::pushed(RunScanJob::class))
        ->map(fn (RunScanJob $job) => $job->delay === null ? 0 : (int) now()->diffInSeconds($job->delay))
        ->sort()->values()->all();
    expect($delays)->toBe([0, 120, 240]);
    Queue::assertPushedOn('scans', RunScanJob::class);
})->group('B1.c');
