<?php

use App\Enums\RequestStatus;
use App\Jobs\RunScanJob;
use App\Jobs\SendErasureRequestJob;
use App\Models\ErasureRequest;
use App\Services\DeadlineCalculator;
use App\Services\LetterGenerator;
use Illuminate\Support\Facades\Queue;

it('[J2.3] empêche tout envoi en file et tout scan planifié pour un agent désactivé', function () {
    Queue::fake();

    $agent = verifiedUserWithGmail();
    $agent->profile->update(['auto_scan' => true]);
    $request = ErasureRequest::factory()->for($agent)->create();

    $this->actingAs($agent)->postJson("/api/requests/{$request->id}/send")->assertAccepted();

    // L'administrateur désactive l'agent avant le passage du worker et du planificateur.
    $agent->forceFill(['deactivated_at' => now()])->save();

    (new SendErasureRequestJob($request))->handle(fakeSender(), app(DeadlineCalculator::class), app(LetterGenerator::class));

    expect(fakeSender()->sent)->toBe([])
        ->and($request->fresh()->status)->toBe(RequestStatus::Draft);

    $this->artisan('scans:run-scheduled')->assertSuccessful();

    Queue::assertNotPushed(RunScanJob::class);
    expect($agent->scans()->count())->toBe(0);
});
