<?php

use App\Enums\Channel;
use App\Enums\RequestStatus;
use App\Enums\SendMethod;
use App\Jobs\SendErasureRequestJob;
use App\Models\ErasureRequest;
use App\Notifications\DeadlinePassed;
use App\Notifications\ReceptionDateMissing;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

/*
 * Le délai de réponse (art. 12.3 du RGPD) court à compter de la RÉCEPTION de la demande, pas de son envoi.
 * E-mail et formulaire : reçus le jour de l'envoi. Courrier : date de l'accusé de réception, saisie par l'agent.
 */

beforeEach(function () {
    Carbon::setTestNow('2026-12-10 10:00:00');
});

function manualDraft(): ErasureRequest
{
    return ErasureRequest::factory()->create(['channel' => Channel::Manual]);
}

it('[A6.a] fixe la réception au jour de l\'envoi pour un formulaire ou un e-mail', function (string $method) {
    $request = manualDraft();

    $this->actingAs($request->user)
        ->postJson("/api/requests/{$request->id}/mark-sent", ['send_method' => $method, 'sent_at' => '2026-12-08 09:00:00'])
        ->assertOk()
        ->assertJson(['send_method' => $method]);

    $request->refresh();
    expect($request->received_at->toDateTimeString())->toBe('2026-12-08 09:00:00')
        ->and($request->due_at->toDateTimeString())->toBe('2027-01-08 09:00:00');
})->with(['form', 'email'])->group('A6.a');

it('[A6.a] laisse la réception vide pour un courrier sans accusé, puis l\'enregistre à part', function () {
    $request = manualDraft();

    $this->actingAs($request->user)
        ->postJson("/api/requests/{$request->id}/mark-sent", ['send_method' => 'post', 'sent_at' => '2026-12-01 09:00:00'])
        ->assertOk()
        ->assertJson(['received_at' => null, 'due_at' => null, 'available_actions' => ['record_reception', 'respond', 'delete']]);

    $this->actingAs($request->user)
        ->postJson("/api/requests/{$request->id}/reception", ['received_at' => '2026-12-04'])
        ->assertOk();

    $request->refresh();
    expect($request->sent_at->toDateString())->toBe('2026-12-01')
        ->and($request->received_at->toDateString())->toBe('2026-12-04')
        ->and($request->events()->where('type', 'reception_recorded')->count())->toBe(1);
})->group('A6.a');

it('[A6.a] refuse une date de réception antérieure à l\'envoi ou dans le futur', function (string $date) {
    $request = manualDraft();
    $this->actingAs($request->user)->postJson("/api/requests/{$request->id}/mark-sent", ['send_method' => 'post', 'sent_at' => '2026-12-01']);

    $this->actingAs($request->user)
        ->postJson("/api/requests/{$request->id}/reception", ['received_at' => $date])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('received_at');

    expect($request->fresh()->received_at)->toBeNull();
})->with(['avant l\'envoi' => '2026-11-30', 'futur' => '2026-12-11'])->group('A6.a');

it('[A6.a] refuse d\'enregistrer deux fois la réception', function () {
    $request = manualDraft();
    $this->actingAs($request->user)->postJson("/api/requests/{$request->id}/mark-sent", ['send_method' => 'form']);

    $this->actingAs($request->user)
        ->postJson("/api/requests/{$request->id}/reception", ['received_at' => '2026-12-10'])
        ->assertConflict();
})->group('A6.a');

it('[A6.a] fixe la réception à l\'envoi pour une lettre partie par Gmail', function () {
    $user = verifiedUserWithGmail();
    $organization = organization(['privacy_email' => 'dpo@exemple.test', 'verified_at' => now()]);
    $request = ErasureRequest::factory()->for($user)->for($organization)->create(['channel' => Channel::Gmail]);

    SendErasureRequestJob::dispatchSync($request);

    $request->refresh();
    expect($request->status)->toBe(RequestStatus::Sent)
        ->and($request->send_method)->toBe(SendMethod::Email)
        ->and($request->received_at->equalTo($request->sent_at))->toBeTrue();
})->group('A6.a');

it('[A6.b] compte l\'échéance d\'un mois depuis la réception du courrier', function () {
    $request = manualDraft();
    $this->actingAs($request->user)->postJson("/api/requests/{$request->id}/mark-sent", ['send_method' => 'post', 'sent_at' => '2026-12-01 09:00:00']);

    $this->actingAs($request->user)->postJson("/api/requests/{$request->id}/reception", ['received_at' => '2026-12-04']);

    expect($request->fresh()->due_at->toDateString())->toBe('2027-01-04');
})->group('A6.b');

it('[A6.b] compte la prolongation de 3 mois depuis la réception', function () {
    $request = manualDraft();
    $this->actingAs($request->user)->postJson("/api/requests/{$request->id}/mark-sent", ['send_method' => 'post', 'sent_at' => '2026-12-01']);
    $this->actingAs($request->user)->postJson("/api/requests/{$request->id}/reception", ['received_at' => '2026-12-04']);

    $this->actingAs($request->user)->postJson("/api/requests/{$request->id}/responses", ['outcome' => 'extended'])->assertOk();

    expect($request->fresh()->due_at->toDateString())->toBe('2027-03-04');
})->group('A6.b');

it('[A6.b] ne passe pas en délai dépassé un courrier envoyé il y a plus d\'un mois mais reçu depuis moins d\'un mois', function () {
    Notification::fake();
    $request = manualDraft();
    $this->actingAs($request->user)->postJson("/api/requests/{$request->id}/mark-sent", ['send_method' => 'post', 'sent_at' => '2026-11-01']);
    $this->actingAs($request->user)->postJson("/api/requests/{$request->id}/reception", ['received_at' => '2026-11-20']);

    $this->artisan('requests:check-deadlines')->assertSuccessful();
    expect($request->fresh()->status)->toBe(RequestStatus::Sent);

    Carbon::setTestNow('2026-12-21 10:00:00');
    $this->artisan('requests:check-deadlines')->assertSuccessful();
    expect($request->fresh()->status)->toBe(RequestStatus::Overdue);
    Notification::assertSentTo($request->user, DeadlinePassed::class);
})->group('A6.b');

it('[A6.c] rappelle une seule fois de saisir la réception d\'un courrier, sans jamais le passer en délai dépassé', function () {
    Notification::fake();
    $request = manualDraft();
    $this->actingAs($request->user)->postJson("/api/requests/{$request->id}/mark-sent", ['send_method' => 'post', 'sent_at' => '2026-12-05']);

    $this->artisan('requests:check-deadlines');
    Notification::assertNotSentTo($request->user, ReceptionDateMissing::class);

    Carbon::setTestNow('2027-02-01 10:00:00');
    $this->artisan('requests:check-deadlines');
    $this->artisan('requests:check-deadlines');

    expect($request->fresh()->status)->toBe(RequestStatus::Sent)
        ->and($request->events()->where('type', 'reception_reminder')->count())->toBe(1);
    Notification::assertSentToTimes($request->user, ReceptionDateMissing::class, 1);
    Notification::assertNotSentTo($request->user, DeadlinePassed::class);
})->group('A6.c');
