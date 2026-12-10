<?php

use App\Enums\Channel;
use App\Enums\RequestStatus;
use App\Models\ErasureRequest;
use Illuminate\Support\Carbon;

it('[sonde J1.2] ne calcule jamais d\'échéance ni de délai dépassé sur un courrier sans date de réception, même après prolongation', function () {
    Carbon::setTestNow('2026-10-20 10:00:00');
    $request = ErasureRequest::factory()->create(['channel' => Channel::Manual]);

    $this->actingAs($request->user)
        ->postJson("/api/requests/{$request->id}/mark-sent", [
            'send_method' => 'post',
            'sent_at' => '2026-10-01',
        ])
        ->assertOk();

    $this->actingAs($request->user)
        ->postJson("/api/requests/{$request->id}/responses", ['outcome' => 'extended']);

    Carbon::setTestNow('2027-01-05 10:00:00');
    $this->artisan('requests:check-deadlines')->assertSuccessful();

    $fresh = $request->fresh();
    expect($fresh->received_at)->toBeNull()
        ->and($fresh->due_at)->toBeNull()
        ->and($fresh->status)->not->toBe(RequestStatus::Overdue);
});
