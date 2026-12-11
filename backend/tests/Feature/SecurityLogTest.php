<?php

use App\Models\Beneficiary;
use App\Models\ErasureRequest;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Services\SecurityLog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/*
 * Journal de sécurité : événements, aucune donnée personnelle en clair, consultation et export
 * par l'admin, purge après la durée configurée.
 */

beforeEach(function () {
    config(['app.mode' => 'structure']);
    Storage::fake('local');
    Notification::fake();
});

function loggedTypes(): array
{
    return SecurityEvent::orderBy('id')->pluck('type')->all();
}

function uploadMandate(User $agent, Beneficiary $beneficiary): int
{
    return test()->actingAs($agent)->postJson("/api/beneficiaries/{$beneficiary->id}/mandates", [
        'file' => UploadedFile::fake()->createWithContent('mandat.pdf', "%PDF-1.4\n%%EOF\n"),
        'signed_on' => now()->subDay()->toDateString(),
        'expires_on' => now()->addYear()->toDateString(),
    ])->assertCreated()->json('id');
}

it('[C3.a] journalise les connexions réussies, échouées et les blocages par limiteur', function () {
    $user = User::factory()->create(['email' => 'camille@asso.test']);

    fromSpa()->postJson('/api/login', ['email' => 'camille@asso.test', 'password' => 'mauvais'])->assertUnprocessable();
    fromSpa()->postJson('/api/login', ['email' => 'camille@asso.test', 'password' => 'password'])->assertOk();

    $failed = SecurityEvent::where('type', SecurityLog::LOGIN_FAILED)->sole();
    expect($failed->context['email_hash'])->toBe(SecurityLog::fingerprint('camille@asso.test'))
        ->and(SecurityEvent::where('type', SecurityLog::LOGIN)->sole()->user_id)->toBe($user->id);

    for ($i = 0; $i < 7; $i++) {
        fromSpa()->postJson('/api/login', ['email' => 'inconnu@asso.test', 'password' => 'x']);
    }
    $throttled = SecurityEvent::where('type', SecurityLog::THROTTLED)->firstOrFail();
    expect($throttled->context)->toEqual(['method' => 'POST', 'route' => 'api/login']);
})->group('C3.a');

it('[C3.a] journalise les refus 403 avec l\'acteur et le gabarit de la route', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $request = ErasureRequest::factory()->for($owner)->create();

    $this->actingAs($other)->getJson("/api/requests/{$request->id}")->assertForbidden();

    $event = SecurityEvent::where('type', SecurityLog::FORBIDDEN)->sole();
    expect($event->user_id)->toBe($other->id)
        ->and($event->context)->toEqual(['method' => 'GET', 'route' => 'api/requests/{erasureRequest}']);
})->group('C3.a');

it('[C3.a] journalise invitation, changement de rôle, désactivation et réactivation', function () {
    $admin = User::factory()->admin()->create();
    $agent = User::factory()->create();

    $this->actingAs($admin)->postJson('/api/admin/invitations', ['email' => 'nouvel@asso.test', 'role' => 'agent'])->assertCreated();
    $this->actingAs($admin)->patchJson("/api/admin/users/{$agent->id}", ['role' => 'admin'])->assertOk();
    $this->actingAs($admin)->postJson("/api/admin/users/{$agent->id}/deactivate")->assertOk();
    $this->actingAs($admin)->postJson("/api/admin/users/{$agent->id}/reactivate")->assertOk();

    expect(loggedTypes())->toBe([
        SecurityLog::INVITATION_SENT, SecurityLog::ROLE_CHANGED, SecurityLog::USER_DEACTIVATED, SecurityLog::USER_REACTIVATED,
    ]);
    expect(SecurityEvent::where('type', SecurityLog::ROLE_CHANGED)->sole())
        ->user_id->toBe($admin->id)->subject_type->toBe('User')->subject_id->toBe($agent->id)->context->toBe(['role' => 'admin']);
})->group('C3.a');

it('[C3.a] journalise le téléversement, la consultation et la révocation d\'un mandat, l\'export et la suppression', function () {
    $agent = User::factory()->create();
    $beneficiary = Beneficiary::factory()->for($agent)->create();
    $request = ErasureRequest::factory()->for($agent)->create();

    $mandateId = uploadMandate($agent, $beneficiary);
    $this->actingAs($agent)->get("/api/beneficiaries/{$beneficiary->id}/mandates/{$mandateId}")->assertOk();
    $this->actingAs($agent)->postJson("/api/beneficiaries/{$beneficiary->id}/mandates/{$mandateId}/revoke")->assertOk();
    $this->actingAs($agent)->getJson("/api/beneficiaries/{$beneficiary->id}/export")->assertOk();
    $this->actingAs($agent)->get('/api/me/export')->assertOk();
    $this->actingAs($agent)->deleteJson("/api/requests/{$request->id}")->assertNoContent();
    $this->actingAs($agent)->deleteJson("/api/beneficiaries/{$beneficiary->id}")->assertNoContent();

    expect(loggedTypes())->toBe([
        SecurityLog::MANDATE_UPLOADED, SecurityLog::MANDATE_VIEWED, SecurityLog::MANDATE_REVOKED,
        SecurityLog::EXPORTED, SecurityLog::EXPORTED, SecurityLog::DELETED, SecurityLog::DELETED,
    ]);
    expect(SecurityEvent::where('type', SecurityLog::MANDATE_VIEWED)->sole())
        ->subject_type->toBe('Mandate')->subject_id->toBe($mandateId)->context->toBe(['beneficiary_id' => $beneficiary->id]);
})->group('C3.a');

it('[C3.a] journalise la suppression d\'un compte, qui survit au compte', function () {
    $agent = User::factory()->create();

    fromSpa()->actingAs($agent)->deleteJson('/api/me', ['password' => 'password'])->assertNoContent();

    expect(SecurityEvent::where('type', SecurityLog::DELETED)->sole())->user_id->toBe($agent->id)->subject_id->toBe($agent->id);
})->group('C3.a');

it('[C3.b] n\'écrit jamais d\'e-mail, de nom ni d\'IP en clair dans le journal', function () {
    $admin = User::factory()->admin()->create(['email' => 'admin.secret@asso.test', 'name' => 'Admine Secrète']);
    $agent = User::factory()->create(['email' => 'agent.secret@asso.test', 'name' => 'Agent Mystère']);
    $beneficiary = Beneficiary::factory()->for($agent)->create(['first_name' => 'Nadia', 'last_name' => 'Benali', 'email' => 'nadia.secret@exemple.test']);

    // Scénario qui touche chaque type d'événement, avec des données personnelles partout.
    // Taille actuelle de chaque journal applicatif : seules les lignes écrites pendant ce test seront relues.
    $logOffsets = collect(glob(storage_path('logs/*.log')) ?: [])->mapWithKeys(fn (string $f) => [$f => (int) filesize($f)]);
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.77']);
    fromSpa()->postJson('/api/login', ['email' => 'agent.secret@asso.test', 'password' => 'faux']);
    fromSpa()->postJson('/api/login', ['email' => 'agent.secret@asso.test', 'password' => 'password']);
    $this->actingAs($admin)->postJson('/api/admin/invitations', ['email' => 'invite.secret@asso.test', 'role' => 'agent'])->assertCreated();
    $this->actingAs($admin)->postJson("/api/admin/users/{$agent->id}/deactivate")->assertOk();
    $this->actingAs($admin)->postJson("/api/admin/users/{$agent->id}/reactivate")->assertOk();
    $this->actingAs(User::factory()->create(['email' => 'curieux.secret@asso.test']))->patchJson("/api/beneficiaries/{$beneficiary->id}", ['phone' => '01'])->assertForbidden();
    $mandateId = uploadMandate($agent, $beneficiary);
    $this->actingAs($agent)->get("/api/beneficiaries/{$beneficiary->id}/mandates/{$mandateId}")->assertOk();
    $this->actingAs($agent)->getJson("/api/beneficiaries/{$beneficiary->id}/export")->assertOk();
    $this->actingAs($admin)->getJson('/api/admin/security-events')->assertOk();

    expect(SecurityEvent::count())->toBeGreaterThanOrEqual(9);
    $dump = json_encode(DB::table('security_events')->get(), JSON_UNESCAPED_UNICODE);
    foreach (['admin.secret', 'agent.secret', 'invite.secret', 'nadia.secret', 'curieux.secret', 'Admine', 'Secrète', 'Mystère', 'Nadia', 'Benali', '203.0.113.77'] as $personal) {
        expect($dump)->not->toContain($personal);
    }
    expect(SecurityEvent::whereNotNull('ip_hash')->value('ip_hash'))->toBe(SecurityLog::fingerprint('203.0.113.77'));

    // Les journaux applicatifs (storage/logs) non plus.
    clearstatcache();
    $logs = collect(glob(storage_path('logs/*.log')) ?: [])
        ->map(fn (string $f) => (string) file_get_contents($f, offset: $logOffsets[$f] ?? 0))
        ->implode("\n");
    foreach (['admin.secret', 'agent.secret', 'invite.secret', 'nadia.secret', 'Benali'] as $personal) {
        expect(str_contains($logs, $personal))->toBeFalse("« {$personal} » écrit dans storage/logs");
    }
})->group('C3.b');

it('[C3.c] laisse l\'admin consulter, filtrer et exporter le journal, et pas les agents', function () {
    $admin = User::factory()->admin()->create();
    $agent = User::factory()->create();
    app(SecurityLog::class)->record(SecurityLog::LOGIN, $agent);
    app(SecurityLog::class)->record(SecurityLog::LOGIN_FAILED, null, null, ['email_hash' => 'abc']);

    $this->actingAs($admin)->getJson('/api/admin/security-events?type=login')
        ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.user_id', $agent->id);

    $csv = $this->actingAs($admin)->get('/api/admin/security-events/export')->assertOk()->streamedContent();
    expect($csv)->toStartWith('id,created_at,type,user_id,subject_type,subject_id,ip_hash,context')
        ->toContain(',login,'.$agent->id.',')->toContain('login_failed');

    $this->actingAs($agent)->getJson('/api/admin/security-events')->assertForbidden();
    $this->actingAs($agent)->get('/api/admin/security-events/export')->assertForbidden();

    // La consultation et l'export par l'admin sont eux-mêmes journalisés.
    expect(SecurityEvent::where('type', SecurityLog::EXPORTED)->where('user_id', $admin->id)->pluck('context')->all())
        ->toBe([['what' => 'security_log_view'], ['what' => 'security_log_export']]);
})->group('C3.c');

it('[C3.d] purge le journal au-delà de la durée configurée', function () {
    config(['security.log_retention_days' => 30]);
    $old = SecurityEvent::create(['type' => 'login', 'created_at' => now()->subDays(31)]);
    $recent = SecurityEvent::create(['type' => 'login', 'created_at' => now()->subDays(29)]);

    $this->artisan('model:prune', ['--model' => [SecurityEvent::class]])->assertSuccessful();

    expect(SecurityEvent::find($old->id))->toBeNull()
        ->and(SecurityEvent::find($recent->id))->not->toBeNull();
})->group('C3.d');
