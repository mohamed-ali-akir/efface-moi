<?php

use App\Enums\CheckOutcome;
use App\Enums\RequestStatus;
use App\Enums\VerificationStatus;
use App\Models\Beneficiary;
use App\Models\ErasureRequest;
use App\Models\Mandate;
use App\Models\User;
use App\Services\ErasureVerifier;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

it('[J3.3] vérifie la présence des données de l\'usager (et non celles de l\'agent) lors du contrôle d\'effacement en mode structure', function () {
    config(['app.mode' => 'structure']);
    Storage::fake('local');

    $agent = User::factory()->create(['name' => 'Camille Agent']);
    $agent->profile->update(['first_name' => 'Camille', 'last_name' => 'Agent', 'phone' => '06 00 00 00 01']);

    $beneficiary = Beneficiary::factory()->for($agent)->create([
        'first_name' => 'Nadia',
        'last_name' => 'Benali',
        'phone' => '06 39 98 11 22',
    ]);
    Mandate::store(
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
            'data_types' => ['name', 'phone'],
        ]);
    $request->transitionTo(RequestStatus::Accepted);

    Http::fake([
        'annuaire.exemple.test/robots.txt' => Http::response('', 404),
        'annuaire.exemple.test/nadia' => Http::response(
            '<h1>BENALI Nadia</h1><p>Tél : 06.39.98.11.22</p>',
            200,
            ['Content-Type' => 'text/html'],
        ),
    ]);

    $check = app(ErasureVerifier::class)->verify($request->fresh());

    expect($check->outcome)->toBe(CheckOutcome::Present)
        ->and($check->matched)->toBe(['name', 'phone'])
        ->and($request->fresh()->verification)->not->toBe(VerificationStatus::Cleared);
});
