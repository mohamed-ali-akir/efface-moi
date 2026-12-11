<?php

use App\Models\Beneficiary;
use App\Models\Mandate;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('[J3.5] ne laisse aucun fichier de mandat orphelin sur le disque quand un agent supprime son compte', function () {
    config(['app.mode' => 'structure']);
    Storage::fake('local');

    $agent = User::factory()->create();
    $beneficiary = Beneficiary::factory()->for($agent)->create();
    $mandate = Mandate::store(
        $beneficiary,
        UploadedFile::fake()->createWithContent('mandat-usager.pdf', "%PDF-1.4\n%%EOF\n"),
        now()->subDays(5)->toDateString(),
        now()->addYear()->toDateString(),
    );

    Storage::disk('local')->assertExists($mandate->path);

    $response = fromSpa()->actingAs($agent)->deleteJson('/api/me', [
        'password' => 'password',
    ]);

    if ($response->status() === 204) {
        expect(Mandate::find($mandate->id))->toBeNull();
        Storage::disk('local')->assertMissing($mandate->path);
    } else {
        expect($response->status())->toBeIn([403, 409, 422])
            ->and($agent->fresh())->not->toBeNull();
    }
});
