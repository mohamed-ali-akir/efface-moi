<?php

use App\Services\Monitoring\Heartbeat;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/*
 * /up : 200 quand la base répond et que le planificateur et chaque worker ont battu depuis moins de 5 min,
 * 503 sinon. Horloge figée : l'âge des battements est contrôlé exactement.
 */

beforeEach(function () {
    Heartbeat::flush();
    config([
        'queue.default' => 'database',
        'monitoring.expect_scheduler' => true,
        'monitoring.workers' => ['mail,default', 'scans'],
        'monitoring.heartbeat_max_age_seconds' => 300,
    ]);
    $this->freezeTime();
});

function beatAll(): void
{
    Heartbeat::beat(Heartbeat::SCHEDULER);
    Heartbeat::beat(Heartbeat::worker('mail,default'));
    Heartbeat::beat(Heartbeat::worker('scans'));
}

it('[D1.a] répond 200 quand la base, le planificateur et les deux workers sont vivants', function () {
    beatAll();
    $this->travel(299)->seconds();

    $this->getJson('/up')->assertOk()
        ->assertExactJson(['status' => 'ok', 'checks' => [
            'database' => 'ok', 'scheduler' => 'ok', 'worker:mail,default' => 'ok', 'worker:scans' => 'ok',
        ]])
        ->assertHeader('Cache-Control', 'no-store, private');
})->group('D1.a');

it('[D1.a] répond 503 si le planificateur n\'a pas battu depuis 5 min', function () {
    beatAll();
    $this->travel(301)->seconds();
    Heartbeat::beat(Heartbeat::worker('mail,default'));
    Heartbeat::beat(Heartbeat::worker('scans'));

    $this->getJson('/up')->assertStatus(503)
        ->assertJsonPath('status', 'down')
        ->assertJsonPath('checks.scheduler', 'stale (301 s)')
        ->assertJsonPath('checks.worker:scans', 'ok');
})->group('D1.a');

it('[D1.a] répond 503 si un seul worker n\'a pas battu depuis 5 min, ou n\'a jamais battu', function () {
    beatAll();
    $this->travel(400)->seconds();
    Heartbeat::beat(Heartbeat::SCHEDULER);
    Heartbeat::beat(Heartbeat::worker('mail,default'));

    $this->getJson('/up')->assertStatus(503)
        ->assertJsonPath('checks.worker:scans', 'stale (400 s)')
        ->assertJsonPath('checks.worker:mail,default', 'ok');

    config(['monitoring.workers' => ['mail,default', 'scans', 'autre']]);
    $this->getJson('/up')->assertStatus(503)->assertJsonPath('checks.worker:autre', 'never');
})->group('D1.a');

it('[D1.a] répond 503 si la base de données est inaccessible', function () {
    beatAll();
    // Connexion par défaut vers un serveur qui ne répond pas ; la base du test (transaction en cours) reste intacte.
    $default = config('database.default');
    config([
        'database.connections.panne' => ['driver' => 'sqlite', 'database' => storage_path('framework/absent/inexistant.sqlite'), 'prefix' => ''],
        'database.default' => 'panne',
    ]);

    $this->getJson('/up')->assertStatus(503)
        ->assertExactJson(['status' => 'down', 'checks' => ['database' => 'unreachable']]);

    config(['database.default' => $default]);
    DB::purge('panne');
})->group('D1.a');

it('[D1.a] le planificateur bat chaque minute et le worker à chaque tour de boucle', function () {
    Artisan::call('schedule:run');
    expect(Heartbeat::last(Heartbeat::SCHEDULER)?->getTimestamp())->toBe(now()->getTimestamp());

    // Le worker n'écrit qu'une fois toutes les 30 s, mais au premier tour toujours.
    event(new Looping('database', 'mail,default'));
    expect(Heartbeat::last(Heartbeat::worker('mail,default'))?->getTimestamp())->toBe(now()->getTimestamp());
    $this->travel(10)->seconds();
    event(new Looping('database', 'mail,default'));
    expect((int) Heartbeat::last(Heartbeat::worker('mail,default'))?->diffInSeconds(now(), true))->toBe(10);
    $this->travel(25)->seconds();
    event(new Looping('database', 'mail,default'));
    expect(Heartbeat::last(Heartbeat::worker('mail,default'))?->getTimestamp())->toBe(now()->getTimestamp());
})->group('D1.a');

it('[D1.a] sans worker (QUEUE_CONNECTION=sync, démo), seuls la base et le planificateur comptent', function () {
    config(['queue.default' => 'sync']);
    Heartbeat::beat(Heartbeat::SCHEDULER);

    $this->getJson('/up')->assertOk()->assertExactJson(['status' => 'ok', 'checks' => ['database' => 'ok', 'scheduler' => 'ok']]);
})->group('D1.a');

it('[D1.a] /up ne passe ni par la session ni par les cookies', function () {
    beatAll();

    $response = $this->get('/up');

    expect($response->headers->getCookies())->toBe([]);
})->group('D1.a');
