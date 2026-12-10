<?php

use App\Enums\Channel;
use App\Enums\FindingSource;
use App\Enums\RequestStatus;
use App\Enums\ScanStatus;
use App\Jobs\RunScanJob;
use App\Jobs\SendErasureRequestJob;
use App\Models\Beneficiary;
use App\Models\ErasureRequest;
use App\Models\Mandate;
use App\Models\User;
use App\Services\DeadlineCalculator;
use App\Services\Identity\Identity;
use App\Services\LetterGenerator;
use App\Services\Scanner\FindingRecorder;
use App\Services\Scanner\Scanner;
use App\Services\Scanner\Sources\ScanSource;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/*
 * Mode structure : aucun envoi ni recherche au nom d'un usager sans mandat en vigueur ;
 * la lettre dit au nom de qui et en vertu de quel mandat l'agent écrit.
 */

const MANDATE_PDF = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";

beforeEach(function () {
    config(['app.mode' => 'structure']);
    Storage::fake('local');
});

function mandatePdf(): UploadedFile
{
    return UploadedFile::fake()->createWithContent('mandat-signe.pdf', MANDATE_PDF);
}

/** Usager de l'agent, avec un mandat dans l'état voulu (valid, expired, revoked) ou aucun (null). */
function beneficiaryWith(User $agent, ?string $state): Beneficiary
{
    $beneficiary = Beneficiary::factory()->for($agent)->create(['first_name' => 'Nadia', 'last_name' => 'Benali']);
    if ($state === null) {
        return $beneficiary;
    }

    [$signed, $expires] = $state === 'expired' ? ['-400 days', '-1 day'] : ['-10 days', '+355 days'];
    $mandate = Mandate::store($beneficiary, mandatePdf(), now()->modify($signed)->toDateString(), now()->modify($expires)->toDateString());
    if ($state === 'revoked') {
        $mandate->forceFill(['revoked_at' => now()])->save();
    }

    return $beneficiary;
}

/** Source de scanner qui note l'identité recherchée. */
function recordingSource(): ScanSource
{
    return new class implements ScanSource
    {
        /** @var list<Identity> */
        public array $searched = [];

        public function key(): FindingSource
        {
            return FindingSource::WebSearch;
        }

        public function scan(Identity $identity): array
        {
            $this->searched[] = $identity;

            return [];
        }
    };
}

it('[A2.b] téléverse le mandat en PDF, chiffré au repos, avec date de signature et date de fin', function () {
    $agent = User::factory()->create();
    $beneficiary = Beneficiary::factory()->for($agent)->create();

    $id = $this->actingAs($agent)->postJson("/api/beneficiaries/{$beneficiary->id}/mandates", [
        'file' => mandatePdf(),
        'signed_on' => now()->subDays(3)->toDateString(),
        'expires_on' => now()->addYear()->toDateString(),
    ])->assertCreated()->assertJson(['state' => 'valid', 'original_name' => 'mandat-signe.pdf'])->json('id');

    $mandate = Mandate::findOrFail($id);
    $stored = Storage::disk('local')->get($mandate->path);
    expect($stored)->not->toContain('%PDF')
        ->and(base64_decode(Crypt::decryptString($stored)))->toBe(MANDATE_PDF)
        ->and($mandate->contents())->toBe(MANDATE_PDF);

    $this->actingAs($agent)->get("/api/beneficiaries/{$beneficiary->id}/mandates/{$id}")
        ->assertOk()->assertHeader('Content-Type', 'application/pdf');
})->group('A2.b');

it('[A2.b] refuse un mandat qui n\'est pas un PDF, signé dans le futur ou sans date de fin valide', function () {
    $agent = User::factory()->create();
    $beneficiary = Beneficiary::factory()->for($agent)->create();
    $url = "/api/beneficiaries/{$beneficiary->id}/mandates";

    $this->actingAs($agent)->postJson($url, [
        'file' => UploadedFile::fake()->createWithContent('mandat.txt', 'pas un pdf'),
        'signed_on' => now()->toDateString(),
        'expires_on' => now()->addYear()->toDateString(),
    ])->assertUnprocessable()->assertJsonValidationErrors('file');

    $this->actingAs($agent)->postJson($url, [
        'file' => mandatePdf(),
        'signed_on' => now()->addDay()->toDateString(),
        'expires_on' => now()->addYear()->toDateString(),
    ])->assertUnprocessable()->assertJsonValidationErrors('signed_on');

    $this->actingAs($agent)->postJson($url, [
        'file' => mandatePdf(),
        'signed_on' => now()->toDateString(),
        'expires_on' => now()->subDay()->toDateString(),
    ])->assertUnprocessable()->assertJsonValidationErrors('expires_on');

    expect(Mandate::count())->toBe(0);
})->group('A2.b');

it('[A2.b] n\'envoie rien sans mandat : ni brouillon au nom de l\'usager, ni envoi, ni relance', function () {
    $agent = verifiedUserWithGmail();
    $beneficiary = beneficiaryWith($agent, null);

    $this->actingAs($agent)->postJson('/api/requests', [
        'url' => 'https://annuaire.exemple.test/nadia',
        'organization_id' => organization()->id,
        'data_types' => ['name'],
        'channel' => Channel::Manual->value,
        'beneficiary_id' => $beneficiary->id,
    ])->assertUnprocessable()->assertJsonValidationErrors('beneficiary_id');

    $gmail = ErasureRequest::factory()->for($agent)->create(['beneficiary_id' => $beneficiary->id]);
    $manual = ErasureRequest::factory()->for($agent)->manual()->create(['beneficiary_id' => $beneficiary->id]);
    $overdue = ErasureRequest::factory()->for($agent)->manual()->status(RequestStatus::Overdue, '-40 days', '-5 days')->create(['beneficiary_id' => $beneficiary->id]);
    Queue::fake();

    $this->actingAs($agent)->postJson("/api/requests/{$gmail->id}/send")->assertConflict();
    $this->actingAs($agent)->postJson("/api/requests/{$manual->id}/mark-sent", ['send_method' => 'email'])->assertConflict();
    $this->actingAs($agent)->postJson("/api/requests/{$overdue->id}/reminder")->assertConflict();

    Queue::assertNothingPushed();
    expect($gmail->fresh()->status)->toBe(RequestStatus::Draft)
        ->and($manual->fresh()->status)->toBe(RequestStatus::Draft)
        ->and($overdue->events()->where('type', 'reminder_sent')->exists())->toBeFalse();
})->group('A2.b');

it('[A2.b] refuse en mode structure une demande sans usager, même pour l\'agent lui-même', function () {
    $agent = User::factory()->create();
    $own = ErasureRequest::factory()->for($agent)->manual()->create();

    $this->actingAs($agent)->postJson('/api/requests', [
        'url' => 'https://annuaire.exemple.test/agent',
        'organization_id' => organization()->id,
        'data_types' => ['name'],
        'own_data_confirmed' => true,
    ])->assertUnprocessable()->assertJsonValidationErrors('beneficiary_id');

    $this->actingAs($agent)->postJson("/api/requests/{$own->id}/mark-sent", ['send_method' => 'email'])->assertConflict();
})->group('A2.b');

it('[A2.c] refuse l\'envoi quand le mandat est expiré ou révoqué', function (string $state) {
    $agent = verifiedUserWithGmail();
    $beneficiary = beneficiaryWith($agent, $state);
    $gmail = ErasureRequest::factory()->for($agent)->create(['beneficiary_id' => $beneficiary->id]);
    $manual = ErasureRequest::factory()->for($agent)->manual()->create(['beneficiary_id' => $beneficiary->id]);
    Queue::fake();

    $this->actingAs($agent)->postJson("/api/requests/{$gmail->id}/send")
        ->assertConflict()->assertJsonFragment(['message' => 'Aucun mandat en vigueur pour cet usager (absent, expiré ou révoqué) : envoi refusé.']);
    $this->actingAs($agent)->postJson("/api/requests/{$manual->id}/mark-sent", ['send_method' => 'email'])->assertConflict();

    Queue::assertNothingPushed();
    expect($manual->fresh()->status)->toBe(RequestStatus::Draft);
})->with(['expired', 'revoked'])->group('A2.c');

it('[A2.c] n\'envoie pas une lettre mise en file si le mandat est révoqué avant le passage du worker', function () {
    $agent = verifiedUserWithGmail();
    $beneficiary = beneficiaryWith($agent, 'valid');
    $request = ErasureRequest::factory()->for($agent)->create(['beneficiary_id' => $beneficiary->id]);
    Queue::fake();

    $this->actingAs($agent)->postJson("/api/requests/{$request->id}/send")->assertAccepted();
    Queue::assertPushed(SendErasureRequestJob::class);

    $mandate = $beneficiary->mandates()->sole();
    $this->actingAs($agent)->postJson("/api/beneficiaries/{$beneficiary->id}/mandates/{$mandate->id}/revoke")
        ->assertOk()->assertJson(['state' => 'revoked']);

    (new SendErasureRequestJob($request))->handle(fakeSender(), app(DeadlineCalculator::class), app(LetterGenerator::class));

    expect(fakeSender()->sent)->toBe([])
        ->and($request->fresh()->status)->toBe(RequestStatus::Draft);
})->group('A2.c');

it('[A2.c] envoie avec un mandat en vigueur', function () {
    $agent = User::factory()->create();
    $beneficiary = beneficiaryWith($agent, 'valid');
    $manual = ErasureRequest::factory()->for($agent)->manual()->create(['beneficiary_id' => $beneficiary->id]);

    $this->actingAs($agent)->postJson("/api/requests/{$manual->id}/mark-sent", ['send_method' => 'email'])->assertOk();

    expect($manual->fresh()->status)->toBe(RequestStatus::Sent);
})->group('A2.c');

it('[A2.d] écrit la lettre au nom de l\'usager, en vertu du mandat, et la signe pour lui', function () {
    config(['team.structure_name' => 'Association Droits Numériques']);
    $agent = User::factory()->create();
    $agent->profile->update(['first_name' => 'Camille', 'last_name' => 'Agent']);
    $beneficiary = beneficiaryWith($agent, 'valid');
    $beneficiary->update(['postal_address' => '3 rue des Lilas, 71100 Chalon-sur-Saône']);
    $mandate = $beneficiary->mandates()->sole();

    $id = $this->actingAs($agent)->postJson('/api/requests', [
        'url' => 'https://annuaire.exemple.test/nadia',
        'organization_id' => organization()->id,
        'data_types' => ['name'],
        'channel' => Channel::Manual->value,
        'beneficiary_id' => $beneficiary->id,
    ])->assertCreated()->json('id');

    $body = ErasureRequest::findOrFail($id)->body;
    $signed = $mandate->signed_on->locale('fr')->isoFormat('D MMMM YYYY');
    $expires = $mandate->expires_on->locale('fr')->isoFormat('D MMMM YYYY');

    expect($body)->toStartWith("Nadia Benali\n3 rue des Lilas, 71100 Chalon-sur-Saône")
        ->toContain('Camille Agent, pour Association Droits Numériques, agissant au nom de Nadia Benali en vertu d\'un mandat signé le '.$signed.' et valable jusqu\'au '.$expires)
        ->toContain('Une copie de ce mandat vous sera transmise sur simple demande.')
        ->toContain("Nadia Benali\nreprésenté(e) par Camille Agent, mandataire")
        ->not->toContain($agent->profile->postal_address ?? 'adresse-absente');
})->group('A2.d');

it('[A2.d] garde la lettre d\'un particulier sans mention de mandat', function () {
    config(['app.mode' => 'particulier']);
    $user = User::factory()->create();

    $id = $this->actingAs($user)->postJson('/api/requests', [
        'url' => 'https://annuaire.exemple.test/moi',
        'organization_id' => organization()->id,
        'data_types' => ['name'],
        'channel' => Channel::Manual->value,
        'own_data_confirmed' => true,
    ])->assertCreated()->json('id');

    expect(ErasureRequest::findOrFail($id)->body)->not->toContain('mandat')->not->toContain('mandataire');
})->group('A2.d');

it('[A2.e] ne recherche que l\'identité d\'un usager sous mandat en vigueur', function () {
    $agent = User::factory()->create(['email_verified_at' => now()]);
    $agent->profile->update(['first_name' => 'Camille', 'last_name' => 'Agent']);
    $valid = beneficiaryWith($agent, 'valid');
    Queue::fake();

    $this->actingAs($agent)->postJson('/api/scans', [])->assertUnprocessable()->assertJsonValidationErrors('beneficiary_id');
    foreach (['expired', 'revoked', null] as $state) {
        $other = beneficiaryWith($agent, $state);
        $this->actingAs($agent)->postJson('/api/scans', ['beneficiary_id' => $other->id])
            ->assertUnprocessable()->assertJsonValidationErrors('beneficiary_id');
    }
    $foreign = beneficiaryWith(User::factory()->create(), 'valid');
    $this->actingAs($agent)->postJson('/api/scans', ['beneficiary_id' => $foreign->id])->assertUnprocessable();

    $this->actingAs($agent)->postJson('/api/scans', ['beneficiary_id' => $valid->id])->assertAccepted();
    Queue::assertPushed(RunScanJob::class, 1);

    $source = recordingSource();
    (new Scanner([$source], app(FindingRecorder::class)))->run($agent->scans()->sole());

    expect($source->searched)->toHaveCount(1)
        ->and($source->searched[0]->fullName())->toBe('Nadia Benali')
        ->and($source->searched[0]->emails)->toBe([strtolower($valid->email)]);
})->group('A2.e');

it('[A2.e] abandonne une recherche en file si le mandat a expiré ou été révoqué depuis', function () {
    $agent = User::factory()->create(['email_verified_at' => now()]);
    $beneficiary = beneficiaryWith($agent, 'valid');
    $scan = $agent->scans()->create(['trigger' => 'manual', 'beneficiary_id' => $beneficiary->id]);
    $beneficiary->mandates()->update(['revoked_at' => now()]);

    $source = recordingSource();
    (new Scanner([$source], app(FindingRecorder::class)))->run($scan);

    expect($source->searched)->toBe([])
        ->and($scan->fresh()->status)->toBe(ScanStatus::Failed);

    $this->artisan('scans:run-scheduled')->assertSuccessful();
    expect($agent->scans()->count())->toBe(1);
})->group('A2.e');
