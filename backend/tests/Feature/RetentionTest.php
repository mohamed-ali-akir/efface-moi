<?php

use App\Enums\RequestStatus;
use App\Models\Beneficiary;
use App\Models\ErasureRequest;
use App\Models\Mandate;
use App\Models\User;
use App\Notifications\InactiveAgentsReport;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/*
 * Conservation exacte (config/retention.php), horloge figée.
 */

function retentionMandate(Beneficiary $beneficiary, string $signed, string $expires): Mandate
{
    return Mandate::store($beneficiary, UploadedFile::fake()->createWithContent('mandat.pdf', "%PDF-1.4\n%%EOF\n"), $signed, $expires);
}

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 12, 12)->setTime(9, 0));
    Storage::fake(Mandate::DISK);
});

it('[B5.a] la clôture d\'une demande enregistre closed_at, distinct de updated_at', function () {
    expect(Schema::hasColumn('erasure_requests', 'closed_at'))->toBeTrue();
    $request = ErasureRequest::factory()->manual()->status(RequestStatus::Accepted)->create();

    $request->transitionTo(RequestStatus::Closed);
    $this->travel(5)->days();
    $request->touch();

    $request->refresh();
    expect($request->closed_at->toDateString())->toBe('2026-12-12')
        ->and($request->updated_at->toDateString())->toBe('2026-12-17');
})->group('B5.a');

it('[B5.b] une demande clôturée est purgée 12 mois après closed_at, même modifiée depuis', function () {
    $old = ErasureRequest::factory()->manual()->status(RequestStatus::Accepted)->create();
    $old->transitionTo(RequestStatus::Closed);
    $recent = ErasureRequest::factory()->manual()->status(RequestStatus::Accepted)->create();

    $this->travel(11)->months();
    $recent->transitionTo(RequestStatus::Closed);
    $old->touch(); // une relecture ne repousse pas la purge
    $this->travel(1)->months();
    $this->travel(1)->days();

    $this->artisan('model:prune', ['--model' => [ErasureRequest::class]])->assertSuccessful();

    expect(ErasureRequest::find($old->id))->toBeNull()
        ->and(ErasureRequest::find($recent->id))->not->toBeNull();
})->group('B5.b');

it('[B5.c] un dossier d\'usager sans demande en cours ni mandat valide est purgé après la durée configurée', function () {
    config(['retention.beneficiaries_months' => 24]);
    $agent = User::factory()->create();
    $idle = Beneficiary::factory()->for($agent)->create();
    $closed = ErasureRequest::factory()->for($agent)->manual()->status(RequestStatus::Accepted)->create(['beneficiary_id' => $idle->id]);
    $closed->transitionTo(RequestStatus::Closed);
    $expired = retentionMandate($idle, '2026-01-01', '2027-01-01');
    $withOpenRequest = Beneficiary::factory()->for($agent)->create();
    ErasureRequest::factory()->for($agent)->manual()->status(RequestStatus::Sent)->create(['beneficiary_id' => $withOpenRequest->id]);
    $withValidMandate = Beneficiary::factory()->for($agent)->create();
    retentionMandate($withValidMandate, '2026-12-01', '2030-12-01');

    $this->travel(25)->months();
    // La demande en cours est toujours « envoyée » : son dossier reste, comme celui au mandat encore valide.
    $this->artisan('model:prune', ['--model' => [Beneficiary::class]])->assertSuccessful();

    expect(Beneficiary::find($idle->id))->toBeNull()
        ->and(ErasureRequest::find($closed->id))->toBeNull()
        ->and(Storage::disk(Mandate::DISK)->exists($expired->path))->toBeFalse()
        ->and(Beneficiary::find($withOpenRequest->id))->not->toBeNull()
        ->and(Beneficiary::find($withValidMandate->id))->not->toBeNull();
})->group('B5.c');

it('[B5.c] la durée de conservation des dossiers se règle par la configuration', function () {
    $agent = User::factory()->create();
    $idle = Beneficiary::factory()->for($agent)->create();
    $this->travel(7)->months();

    config(['retention.beneficiaries_months' => 24]);
    $this->artisan('model:prune', ['--model' => [Beneficiary::class]])->assertSuccessful();
    expect(Beneficiary::find($idle->id))->not->toBeNull();

    config(['retention.beneficiaries_months' => 6]);
    $this->artisan('model:prune', ['--model' => [Beneficiary::class]])->assertSuccessful();
    expect(Beneficiary::find($idle->id))->toBeNull();
})->group('B5.c');

it('[B5.d] un mandat expiré ou révoqué depuis la durée configurée est supprimé, fichier compris', function () {
    config(['retention.mandates_months' => 12]);
    $beneficiary = Beneficiary::factory()->create();
    $expiredLong = retentionMandate($beneficiary, '2024-01-01', '2025-06-30');
    $expiredRecent = retentionMandate($beneficiary, '2025-01-01', '2026-06-30');
    $revoked = retentionMandate($beneficiary, '2025-01-01', '2028-01-01');
    $revoked->forceFill(['revoked_at' => now()->subMonths(13)])->save();
    $valid = retentionMandate($beneficiary, '2026-01-01', '2028-01-01');

    $this->artisan('model:prune', ['--model' => [Mandate::class]])->assertSuccessful();

    expect(Mandate::pluck('id')->sort()->values()->all())->toBe([$expiredRecent->id, $valid->id])
        ->and(Storage::disk(Mandate::DISK)->exists($expiredLong->path))->toBeFalse()
        ->and(Storage::disk(Mandate::DISK)->exists($revoked->path))->toBeFalse()
        ->and(Storage::disk(Mandate::DISK)->exists($valid->path))->toBeTrue();
})->group('B5.d');

it('[B5.e] un agent sans connexion ou désactivé depuis la durée configurée est signalé, puis anonymisé', function () {
    Notification::fake();
    config(['app.mode' => 'structure', 'retention.agents_inactive_months' => 12, 'retention.agents_anonymize_after_days' => 30]);
    $admin = User::factory()->admin()->create(['email_verified_at' => now(), 'last_login_at' => now()]);
    $idle = User::factory()->create(['name' => 'Sacha Inactif', 'email' => 'sacha@exemple.test', 'last_login_at' => now()->subMonths(13)]);
    $disabled = User::factory()->create(['deactivated_at' => now()->subMonths(14), 'last_login_at' => now()->subMonths(14)]);
    $active = User::factory()->create(['last_login_at' => now()->subMonth()]);
    $comeback = User::factory()->create(['email' => 'retour@exemple.test', 'last_login_at' => now()->subMonths(13)]);
    $beneficiary = Beneficiary::factory()->for($idle)->create();

    $this->artisan('agents:review-inactive')->assertSuccessful();

    Notification::assertSentTo($admin, InactiveAgentsReport::class, fn ($n) => $n->userIds === [$idle->id, $disabled->id, $comeback->id]);
    expect($active->fresh()->inactivity_notified_at)->toBeNull()
        ->and($idle->fresh()->anonymized_at)->toBeNull();

    // Pas de nouveau signalement le lendemain ; une reconnexion annule celui de $comeback.
    $this->travel(1)->days();
    Notification::fake();
    $this->artisan('agents:review-inactive')->assertSuccessful();
    Notification::assertNothingSent();
    fromSpa()->postJson('/api/login', ['email' => 'retour@exemple.test', 'password' => 'password'])->assertOk();
    expect($comeback->fresh()->inactivity_notified_at)->toBeNull();

    $this->travel(30)->days();
    $this->artisan('agents:review-inactive')->assertSuccessful();

    $idle->refresh();
    expect($idle->anonymized_at)->not->toBeNull()
        ->and($idle->name)->toBe('Agent anonymisé n° '.$idle->id)
        ->and($idle->email)->not->toContain('sacha')
        ->and($idle->deactivated_at)->not->toBeNull()
        ->and($disabled->fresh()->anonymized_at)->not->toBeNull()
        ->and($comeback->fresh()->anonymized_at)->toBeNull()
        ->and($admin->fresh()->anonymized_at)->toBeNull()
        // Le dossier de l'usager reste dans la structure.
        ->and(Beneficiary::find($beneficiary->id))->not->toBeNull();
    // Plus aucune trace du nom ni de l'adresse en base.
    expect(DB::table('users')->where('email', 'sacha@exemple.test')->exists())->toBeFalse();
    fromSpa()->postJson('/api/login', ['email' => 'sacha@exemple.test', 'password' => 'password'])->assertUnprocessable();
})->group('B5.e');
