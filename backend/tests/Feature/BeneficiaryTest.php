<?php

use App\Enums\EventType;
use App\Enums\FindingSource;
use App\Enums\FindingStatus;
use App\Models\Beneficiary;
use App\Models\ErasureRequest;
use App\Models\Finding;
use App\Models\Mandate;
use App\Models\RequestEvent;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/*
 * Mode structure : dossier d'usager distinct du profil de l'agent, export et effacement complets.
 */

beforeEach(function () {
    config(['app.mode' => 'structure']);
    Storage::fake('local');
});

function storeMandateFor(Beneficiary $beneficiary): Mandate
{
    return Mandate::store(
        $beneficiary,
        UploadedFile::fake()->createWithContent('mandat.pdf', "%PDF-1.4\n%%EOF\n"),
        now()->subDays(5)->toDateString(),
        now()->addYear()->toDateString(),
    );
}

it('[A2.a] crée un dossier d\'usager distinct du profil de l\'agent, coordonnées chiffrées', function () {
    $agent = User::factory()->create();
    $agent->profile->update(['first_name' => 'Camille', 'last_name' => 'Agent']);

    $id = $this->actingAs($agent)->postJson('/api/beneficiaries', [
        'first_name' => 'Nadia',
        'last_name' => 'Benali',
        'email' => 'nadia@exemple.test',
        'postal_address' => '3 rue des Lilas',
        'phone' => '06 12 34 56 78',
    ])->assertCreated()->assertJson(['first_name' => 'Nadia', 'has_valid_mandate' => false])->json('id');

    $row = DB::table('beneficiaries')->find($id);
    foreach (['first_name' => 'Nadia', 'last_name' => 'Benali', 'email' => 'nadia@exemple.test', 'postal_address' => '3 rue des Lilas', 'phone' => '06 12 34 56 78'] as $column => $clear) {
        expect($row->{$column})->not->toContain($clear);
    }

    // Le profil de l'agent n'est pas touché.
    expect($agent->profile->fresh()->fullName())->toBe('Camille Agent');
    $this->actingAs($agent)->getJson('/api/beneficiaries')->assertOk()->assertJsonCount(1)->assertJsonPath('0.last_name', 'Benali');
})->group('A2.a');

it('[A2.a] cloisonne les dossiers entre agents et les réserve au mode structure', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $beneficiary = Beneficiary::factory()->for($owner)->create();

    $this->actingAs($other)->getJson("/api/beneficiaries/{$beneficiary->id}")->assertForbidden();
    $this->actingAs($other)->getJson("/api/beneficiaries/{$beneficiary->id}/export")->assertForbidden();
    $this->actingAs($other)->deleteJson("/api/beneficiaries/{$beneficiary->id}")->assertForbidden();
    $this->actingAs($other)->getJson('/api/beneficiaries')->assertOk()->assertJsonCount(0);

    config(['app.mode' => 'particulier']);
    $this->actingAs($owner)->getJson('/api/beneficiaries')->assertNotFound();
})->group('A2.a');

it('[A2.f] exporte les données d\'un usager : identité, mandat, demandes et historique, recherches', function () {
    $agent = User::factory()->create();
    $beneficiary = Beneficiary::factory()->for($agent)->create(['first_name' => 'Nadia']);
    $mandate = storeMandateFor($beneficiary);
    $request = ErasureRequest::factory()->for($agent)->create(['beneficiary_id' => $beneficiary->id]);
    $request->recordEvent(EventType::Created, []);
    $scan = $agent->scans()->create(['trigger' => 'manual', 'beneficiary_id' => $beneficiary->id]);
    // Autre usager et demande de l'agent : absents de l'export.
    ErasureRequest::factory()->for($agent)->create();

    $export = $this->actingAs($agent)->getJson("/api/beneficiaries/{$beneficiary->id}/export")->assertOk()->json();

    expect($export['beneficiary']['first_name'])->toBe('Nadia')
        ->and($export['mandates'])->toHaveCount(1)
        ->and($export['mandates'][0]['id'])->toBe($mandate->id)
        ->and(base64_decode($export['mandates'][0]['file_base64']))->toBe("%PDF-1.4\n%%EOF\n")
        ->and(collect($export['requests'])->pluck('id')->all())->toBe([$request->id])
        ->and($export['requests'][0]['events'])->not->toBeEmpty()
        ->and(collect($export['scans'])->pluck('id')->all())->toBe([$scan->id]);
})->group('A2.f');

it('[A2.f] efface un usager avec ses demandes, son mandat (fichier compris) et son historique', function () {
    $agent = User::factory()->create();
    $beneficiary = Beneficiary::factory()->for($agent)->create();
    $mandate = storeMandateFor($beneficiary);
    $request = ErasureRequest::factory()->for($agent)->create(['beneficiary_id' => $beneficiary->id]);
    $request->recordEvent(EventType::Created, []);
    $scan = $agent->scans()->create(['trigger' => 'manual', 'beneficiary_id' => $beneficiary->id]);
    $finding = Finding::forceCreate([
        'user_id' => $agent->id,
        'scan_id' => $scan->id,
        'source' => FindingSource::WebSearch,
        'url' => 'https://annuaire.exemple.test/nadia',
        'url_hash' => hash('sha256', 'annuaire.exemple.test/nadia'),
        'domain' => 'annuaire.exemple.test',
        'matched' => ['name'],
        'confidence' => 60,
        'first_seen_at' => now(),
        'last_seen_at' => now(),
        'status' => FindingStatus::New,
    ]);
    $kept = ErasureRequest::factory()->for($agent)->create();
    Storage::disk('local')->assertExists($mandate->path);

    $this->actingAs($agent)->deleteJson("/api/beneficiaries/{$beneficiary->id}")->assertNoContent();

    Storage::disk('local')->assertMissing($mandate->path);
    expect(Beneficiary::find($beneficiary->id))->toBeNull()
        ->and(Mandate::find($mandate->id))->toBeNull()
        ->and(ErasureRequest::find($request->id))->toBeNull()
        ->and(RequestEvent::where('erasure_request_id', $request->id)->exists())->toBeFalse()
        ->and($agent->scans()->find($scan->id))->toBeNull()
        ->and(Finding::find($finding->id))->toBeNull()
        ->and(ErasureRequest::find($kept->id))->not->toBeNull();
})->group('A2.f');

it('indique au front qui peut modifier le dossier : l\'agent qui suit l\'usager, pas un admin ni un autre agent', function () {
    $agent = User::factory()->create(['email_verified_at' => now()]);
    $other = User::factory()->create(['email_verified_at' => now()]);
    $admin = User::factory()->admin()->create(['email_verified_at' => now()]);
    $beneficiary = Beneficiary::factory()->for($agent)->create();

    expect($this->actingAs($agent)->getJson("/api/beneficiaries/{$beneficiary->id}")->assertOk()->json('can_manage'))->toBeTrue()
        ->and($this->actingAs($admin)->getJson("/api/beneficiaries/{$beneficiary->id}")->assertOk()->json('can_manage'))->toBeFalse()
        ->and($this->actingAs($admin)->getJson('/api/beneficiaries')->assertOk()->json('0.can_manage'))->toBeFalse();
    $this->actingAs($other)->getJson("/api/beneficiaries/{$beneficiary->id}")->assertForbidden();
});
