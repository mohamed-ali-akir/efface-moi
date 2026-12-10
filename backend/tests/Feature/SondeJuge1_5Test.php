<?php

use App\Enums\RequestStatus;
use App\Jobs\VerifyErasureJob;
use App\Models\ErasureRequest;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

it('[sonde J1.5] interdit à un compte dont l\'e-mail n\'est pas vérifié de déclencher une lecture HTTP sortante via /verify', function () {
    Queue::fake();
    $unverifiedUser = User::factory()->unverified()->create();
    $request = ErasureRequest::factory()->for($unverifiedUser)->status(RequestStatus::Sent)->create();
    $request->transitionTo(RequestStatus::Accepted);

    $this->actingAs($unverifiedUser)
        ->postJson("/api/requests/{$request->id}/verify")
        ->assertForbidden();

    Queue::assertNotPushed(VerifyErasureJob::class);
});
