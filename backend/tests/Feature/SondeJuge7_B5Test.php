<?php

use App\Enums\RequestStatus;
use App\Models\Beneficiary;
use App\Models\ErasureRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/*
 * Refus B5 du juge 7 : reprise des demandes d'un agent anonymisé, réactivation durable, conservation des dossiers
 * comptée depuis la clôture des demandes.
 */

it('un admin actif reprend les demandes d\'un agent anonymisé, pas celles d\'un agent en activité', function () {
    config(['app.mode' => 'structure']);
    $admin = User::factory()->admin()->create(['last_login_at' => now()]);
    $gone = User::factory()->create(['anonymized_at' => now(), 'deactivated_at' => now()]);
    $active = User::factory()->create(['last_login_at' => now()]);
    $orphan = ErasureRequest::factory()->for($gone)->manual()->status(RequestStatus::Closed)->create();
    $other = ErasureRequest::factory()->for($active)->manual()->status(RequestStatus::Sent)->create();

    $this->actingAs($admin)->getJson("/api/requests/{$orphan->id}")->assertOk();
    $this->actingAs($admin)->getJson("/api/requests/{$other->id}")->assertForbidden();
    $this->actingAs($admin)->deleteJson("/api/requests/{$other->id}")->assertForbidden();
    $this->actingAs($admin)->deleteJson("/api/requests/{$orphan->id}")->assertNoContent();
    expect(ErasureRequest::find($orphan->id))->toBeNull();

    // Un admin désactivé ne reprend rien, un agent non plus.
    $orphan2 = ErasureRequest::factory()->for($gone)->manual()->status(RequestStatus::Closed)->create();
    $admin->forceFill(['deactivated_at' => now()])->save();
    $this->actingAs($admin->fresh())->getJson("/api/requests/{$orphan2->id}")->assertForbidden();
    $this->actingAs($active)->getJson("/api/requests/{$orphan2->id}")->assertForbidden();
});

it('un agent réactivé n\'est pas de nouveau signalé inactif le lendemain', function () {
    Notification::fake();
    config(['app.mode' => 'structure', 'retention.agents_inactive_months' => 12, 'retention.agents_anonymize_after_days' => 30]);
    $admin = User::factory()->admin()->create(['last_login_at' => now()]);
    $agent = User::factory()->create(['last_login_at' => now()->subMonths(13)]);

    $this->artisan('agents:review-inactive')->assertSuccessful();
    expect($agent->fresh()->inactivity_notified_at)->not->toBeNull();
    $this->actingAs($admin)->postJson("/api/admin/users/{$agent->id}/reactivate")->assertOk();

    $this->travel(1)->days();
    $this->artisan('agents:review-inactive')->assertSuccessful();
    $this->travel(31)->days();
    $this->artisan('agents:review-inactive')->assertSuccessful();

    $fresh = $agent->fresh();
    expect($fresh->inactivity_notified_at)->toBeNull()
        ->and($fresh->anonymized_at)->toBeNull()
        ->and($fresh->isActive())->toBeTrue();
});

it('la conservation d\'un dossier part de la clôture de ses demandes, pas de leur dernière modification', function () {
    config(['retention.beneficiaries_months' => 24, 'retention.mandates_months' => 6]);
    $agent = User::factory()->create();
    $beneficiary = Beneficiary::factory()->for($agent)->create();
    $request = ErasureRequest::factory()->for($agent)->manual()->status(RequestStatus::Closed)->create(['beneficiary_id' => $beneficiary->id]);
    // Clôturée il y a 25 mois, touchée hier (vérification automatique, export…).
    DB::table('erasure_requests')->where('id', $request->id)->update(['closed_at' => now()->subMonths(25), 'updated_at' => now()->subDay()]);
    DB::table('beneficiaries')->where('id', $beneficiary->id)->update(['updated_at' => now()->subMonths(25)]);

    expect(Beneficiary::query()->getModel()->prunable()->pluck('id')->all())->toBe([$beneficiary->id]);

    // Clôturée il y a 23 mois : le dossier est gardé.
    DB::table('erasure_requests')->where('id', $request->id)->update(['closed_at' => now()->subMonths(23)]);
    expect((new Beneficiary)->prunable()->pluck('id')->all())->toBe([]);
});
