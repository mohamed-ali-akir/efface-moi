<?php

use App\Enums\EventType;
use App\Enums\RequestStatus;
use App\Models\ErasureRequest;
use App\Models\RequestEvent;
use App\Models\User;
use App\Notifications\DeadlinePassed;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;

/*
 * Transitions atomiques : statut, historique et alerte vont ensemble ; une alerte qui échoue laisse une trace.
 */

function pastDueRequest(): ErasureRequest
{
    $agent = User::factory()->create(['email_verified_at' => now()]);

    return ErasureRequest::factory()->for($agent)->manual()->status(RequestStatus::Sent, '-40 days', '-2 days')->create();
}

it('[B3.a] délai dépassé : statut, ligne d\'historique et e-mail d\'alerte, l\'e-mail seulement après la validation', function () {
    // File « sync » : l'alerte part tout de suite… mais seulement une fois la transaction validée (afterCommit).
    config(['queue.default' => 'sync']);
    Mail::fake();
    $request = pastDueRequest();
    // Niveau de transaction de la base au moment de l'envoi : celui du test lui-même (RefreshDatabase) si
    // l'alerte part après la validation, un niveau de plus si elle partait au milieu de la transaction.
    $baseLevel = DB::transactionLevel();
    $levelAtSend = null;
    $statusAtSend = null;
    Event::listen(NotificationSending::class, function () use ($request, &$levelAtSend, &$statusAtSend) {
        $levelAtSend = DB::transactionLevel();
        $statusAtSend = DB::table('erasure_requests')->where('id', $request->id)->value('status');
    });

    $this->artisan('requests:check-deadlines')->assertSuccessful();

    expect($request->fresh()->status)->toBe(RequestStatus::Overdue)
        ->and($request->events()->where('type', EventType::Overdue)->count())->toBe(1)
        ->and($levelAtSend)->toBe($baseLevel)
        ->and($statusAtSend)->toBe('overdue');
})->group('B3.a');

it('[B3.a] si l\'historique ne s\'écrit pas, rien ne change et aucune alerte ne part', function () {
    config(['queue.default' => 'sync']);
    Mail::fake();
    $request = pastDueRequest();
    $sent = 0;
    Event::listen(NotificationSent::class, function () use (&$sent) {
        $sent++;
    });
    // Panne au moment d'écrire la ligne d'historique (disque plein, contrainte…).
    RequestEvent::creating(function (RequestEvent $event) {
        if ($event->type === EventType::Overdue) {
            throw new RuntimeException('écriture impossible');
        }
    });

    expect(fn () => $this->artisan('requests:check-deadlines'))->toThrow(RuntimeException::class);

    expect($request->fresh()->status)->toBe(RequestStatus::Sent)
        ->and($request->events()->where('type', EventType::Overdue)->exists())->toBeFalse()
        ->and($sent)->toBe(0);
})->group('B3.a');

it('[B3.b] une alerte qui échoue après tous ses essais laisse une trace dans l\'historique de la demande', function () {
    $request = pastDueRequest();
    $this->artisan('requests:check-deadlines')->assertSuccessful();

    // Ce qu'appelle le worker quand les essais sont épuisés (SMTP en panne).
    $job = new SendQueuedNotifications($request->user, new DeadlinePassed($request), ['mail']);
    $job->failed(new TransportException('Connexion au serveur SMTP impossible'));

    $event = $request->events()->where('type', EventType::AlertFailed)->sole();
    expect($event->payload)->toBe(['alert' => 'deadline_passed', 'error' => 'TransportException'])
        ->and($request->fresh()->status)->toBe(RequestStatus::Overdue);

    // L'agent la voit dans la demande, avec un libellé clair.
    $labels = collect($this->actingAs($request->user)->getJson("/api/requests/{$request->id}")->assertOk()->json('events'))
        ->pluck('label');
    expect($labels)->toContain('L\'e-mail d\'alerte n\'a pas pu partir : la demande reste à traiter');
})->group('B3.b');
