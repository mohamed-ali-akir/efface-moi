<?php

use App\Enums\Channel;
use App\Models\Beneficiary;
use App\Models\Mandate;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('[J3.1] empêche de renommer un usager en gardant valide le mandat signé pour l\'ancienne identité', function () {
    config(['app.mode' => 'structure']);
    Storage::fake('local');

    $agent = User::factory()->create();
    $beneficiary = Beneficiary::factory()->for($agent)->create([
        'first_name' => 'Nadia',
        'last_name' => 'Benali',
    ]);
    Mandate::store(
        $beneficiary,
        UploadedFile::fake()->createWithContent('mandat-nadia.pdf', "%PDF-1.4\n%%EOF\n"),
        now()->subDays(5)->toDateString(),
        now()->addYear()->toDateString(),
    );

    // L'agent remplace l'identité de l'usager par celle d'un tiers sans fournir de nouveau mandat.
    $patch = $this->actingAs($agent)->patchJson("/api/beneficiaries/{$beneficiary->id}", [
        'first_name' => 'Jean',
        'last_name' => 'Dupont',
    ]);

    if (in_array($patch->status(), [409, 422], true)) {
        expect($beneficiary->fresh()->fullName())->toBe('Nadia Benali');
    } else {
        $patch->assertOk();
        expect($beneficiary->fresh()->hasValidMandate())->toBeFalse();

        $this->actingAs($agent)->postJson('/api/requests', [
            'url' => 'https://annuaire.exemple.test/jean-dupont',
            'organization_id' => organization()->id,
            'data_types' => ['name'],
            'channel' => Channel::Manual->value,
            'beneficiary_id' => $beneficiary->id,
        ])->assertUnprocessable();
    }
});
