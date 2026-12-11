<?php

use App\Enums\RequestStatus;
use App\Enums\VerificationStatus;
use App\Jobs\VerifyErasureJob;
use App\Models\Beneficiary;
use App\Models\ErasureRequest;
use App\Models\Mandate;
use App\Models\User;
use App\Services\ErasureVerifier;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

it('refuse et abandonne la vérification d\'effacement en mode structure si le mandat est révoqué ou l\'agent désactivé', function () {
    config(['app.mode' => 'structure']);
    Storage::fake('local');
    Queue::fake();
    Http::fake([
        'annuaire.exemple.test/robots.txt' => Http::response('', 404),
        'annuaire.exemple.test/*' => Http::response('<h1>Nadia Benali</h1>', 200, ['Content-Type' => 'text/html']),
    ]);

    $agent = User::factory()->create(['email_verified_at' => now()]);
    $beneficiary = Beneficiary::factory()->for($agent)->create([
        'first_name' => 'Nadia',
        'last_name' => 'Benali',
    ]);
    $mandate = Mandate::store(
        $beneficiary,
        UploadedFile::fake()->createWithContent('mandat.pdf', "%PDF-1.4\n%%EOF\n"),
        now()->subDays(5)->toDateString(),
        now()->addYear()->toDateString(),
    );

    $request = ErasureRequest::factory()->for($agent)
        ->status(RequestStatus::Sent)
        ->create([
            'beneficiary_id' => $beneficiary->id,
            'url' => 'https://annuaire.exemple.test/nadia',
            'data_types' => ['name'],
        ]);
    $request->transitionTo(RequestStatus::Accepted);
    $request->forceFill(['verification' => VerificationStatus::Pending, 'next_check_at' => now()->subHour()])->save();

    // 1. Mandat révoqué : ni la route /verify ni le job en file ne doivent interroger le site externe.
    $mandate->forceFill(['revoked_at' => now()])->save();

    $response = $this->actingAs($agent)->postJson("/api/requests/{$request->id}/verify");
    expect($response->status())->toBeIn([403, 409, 422]);
    Queue::assertNotPushed(VerifyErasureJob::class);

    (new VerifyErasureJob($request, manual: true))->handle(app(ErasureVerifier::class));
    Http::assertNothingSent();
    expect($request->checks()->count())->toBe(0);

    // 2. Agent désactivé (même sous nouveau mandat valide) : la tâche planifiée et le worker n'exécutent rien.
    Mandate::store(
        $beneficiary,
        UploadedFile::fake()->createWithContent('mandat-2.pdf', "%PDF-1.4\n%%EOF\n"),
        now()->subDay()->toDateString(),
        now()->addYear()->toDateString(),
    );
    $agent->forceFill(['deactivated_at' => now()])->save();

    $this->artisan('requests:verify-erasures')->assertSuccessful();
    Queue::assertNotPushed(VerifyErasureJob::class);

    (new VerifyErasureJob($request->fresh()))->handle(app(ErasureVerifier::class));
    Http::assertNothingSent();
    expect($request->checks()->count())->toBe(0);
});
