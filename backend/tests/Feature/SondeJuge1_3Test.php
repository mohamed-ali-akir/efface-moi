<?php

use App\Enums\Channel;
use App\Models\ErasureRequest;
use Illuminate\Support\Carbon;

it('[sonde J1.3] refuse une date et heure de réception antérieure à l\'envoi le même jour', function () {
    Carbon::setTestNow('2026-12-10 10:00:00');
    $request = ErasureRequest::factory()->create(['channel' => Channel::Manual]);

    $this->actingAs($request->user)
        ->postJson("/api/requests/{$request->id}/mark-sent", [
            'send_method' => 'post',
            'sent_at' => '2026-12-05 16:00:00',
        ])
        ->assertOk();

    $this->actingAs($request->user)
        ->postJson("/api/requests/{$request->id}/reception", [
            'received_at' => '2026-12-05 08:00:00',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('received_at');

    expect($request->fresh()->received_at)->toBeNull();
});
