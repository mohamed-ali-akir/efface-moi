<?php

use App\Enums\Channel;
use App\Models\Beneficiary;
use App\Models\ErasureRequest;
use App\Models\Mandate;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('[J3.2] ne supprime jamais la mention de mandat ni la signature mandataire lors d\'une régénération de brouillon après révocation du mandat', function () {
    config(['app.mode' => 'structure']);
    Storage::fake('local');

    $agent = User::factory()->create();
    $agent->profile->update(['first_name' => 'Camille', 'last_name' => 'Agent']);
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

    $id = $this->actingAs($agent)->postJson('/api/requests', [
        'url' => 'https://annuaire.exemple.test/nadia',
        'organization_id' => organization()->id,
        'data_types' => ['name'],
        'channel' => Channel::Manual->value,
        'beneficiary_id' => $beneficiary->id,
    ])->assertCreated()->json('id');

    $this->actingAs($agent)
        ->postJson("/api/beneficiaries/{$beneficiary->id}/mandates/{$mandate->id}/revoke")
        ->assertOk();

    $response = $this->actingAs($agent)->patchJson("/api/requests/{$id}", [
        'identity_block' => true,
        'regenerate_letter' => true,
    ]);

    $fresh = ErasureRequest::findOrFail($id);
    if (! in_array($response->status(), [409, 422], true)) {
        $response->assertOk();
    }

    expect($fresh->body)->toContain('en vertu d\'un mandat')
        ->and($fresh->body)->toContain('mandataire');
});
