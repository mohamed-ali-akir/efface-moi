<?php

use App\Enums\Channel;
use App\Models\Beneficiary;
use App\Models\ErasureRequest;
use App\Models\Mandate;
use App\Models\Organization;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Services\SecurityLog;
use Database\Seeders\OrganizationSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/*
 * Annuaire modéré (mode structure) : validation par un admin, contacts en attente masqués et jamais
 * utilisés pour un envoi automatique, contacts à revérifier, import CSV, seeder sans contact inventé.
 */

beforeEach(function () {
    config(['app.mode' => 'structure']);
});

function pendingOrganization(User $creator): Organization
{
    $organization = new Organization(['name' => 'Annuaire Local', 'domain' => 'annuaire-local.test', 'category' => 'directory', 'privacy_email' => 'dpo@annuaire-local.test']);
    $organization->forceFill(['created_by' => $creator->id, 'user_created' => true])->save();

    return $organization;
}

function verifiedUser(): User
{
    return User::factory()->create(['email_verified_at' => now()]);
}

it('[A4.a] seul un admin valide un contact, avec sa source, et la date de vérification est posée', function () {
    $agent = verifiedUser();
    $admin = User::factory()->admin()->create(['email_verified_at' => now()]);
    $organization = pendingOrganization($agent);
    $payload = ['privacy_email' => 'dpo@annuaire-local.test', 'contact_source_url' => 'https://annuaire-local.test/confidentialite'];

    $this->actingAs($agent)->postJson("/api/admin/organizations/{$organization->id}/verify", $payload)->assertForbidden();
    $this->actingAs($admin)->getJson('/api/admin/organizations?status=pending')->assertOk()->assertJsonPath('0.id', $organization->id);

    $this->actingAs($admin)->postJson("/api/admin/organizations/{$organization->id}/verify", ['privacy_email' => 'dpo@annuaire-local.test'])
        ->assertUnprocessable()->assertJsonValidationErrors('contact_source_url');
    $this->actingAs($admin)->postJson("/api/admin/organizations/{$organization->id}/verify", ['contact_source_url' => 'https://annuaire-local.test/c'])
        ->assertUnprocessable()->assertJsonValidationErrors(['privacy_email', 'privacy_form_url']);

    $this->freezeTime();
    $this->actingAs($admin)->postJson("/api/admin/organizations/{$organization->id}/verify", $payload)
        ->assertOk()->assertJsonPath('verified', true)->assertJsonPath('contact_source_url', 'https://annuaire-local.test/confidentialite');

    expect($organization->fresh())
        ->verified_by->toBe($admin->id)
        ->verified_at->toDateTimeString()->toBe(now()->toDateTimeString());
    expect(SecurityEvent::where('type', SecurityLog::CONTACT_VERIFIED)->sole()->subject_id)->toBe($organization->id);

    // Un agent ne peut pas poser lui-même la vérification en créant l'organisme.
    $this->actingAs($agent)->postJson('/api/organizations', [
        'name' => 'Autre', 'domain' => 'autre.test', 'category' => 'directory', 'privacy_email' => 'x@autre.test',
        'verified_at' => now()->toDateString(), 'contact_source_url' => 'https://autre.test',
    ])->assertCreated()->assertJsonPath('verified', false)->assertJsonPath('verified_at', null);
})->group('A4.a');

it('[A4.b] un contact saisi par un agent reste en attente et n\'est pas montré aux autres agents', function () {
    $author = verifiedUser();
    $other = verifiedUser();
    $organization = pendingOrganization($author);

    $find = fn (User $user) => collect($this->actingAs($user)->getJson('/api/organizations?search=Annuaire Local')->assertOk()->json())->firstWhere('id', $organization->id);

    expect($find($author))->toMatchArray(['privacy_email' => 'dpo@annuaire-local.test', 'verified' => false])
        ->and($find($other))->toMatchArray(['privacy_email' => null, 'contacts_hidden' => true]);

    // Refus par l'admin : le contact disparaît, l'organisme reste.
    $admin = User::factory()->admin()->create(['email_verified_at' => now()]);
    $this->actingAs($admin)->postJson("/api/admin/organizations/{$organization->id}/reject")->assertOk();
    expect($organization->fresh()->privacy_email)->toBeNull();
})->group('A4.b');

it('[A4.c] envoi automatique seulement vers un contact vérifié, même pour l\'agent qui l\'a saisi', function () {
    $author = verifiedUser();
    $organization = pendingOrganization($author);
    Storage::fake('local');
    config(['services.mail_sender' => 'smtp']);
    $beneficiary = Beneficiary::factory()->for($author)->create();
    Mandate::store($beneficiary, UploadedFile::fake()->createWithContent('m.pdf', "%PDF-1.4\n%%EOF\n"), now()->subDay()->toDateString(), now()->addYear()->toDateString());
    $request = ErasureRequest::factory()->for($author)->create([
        'organization_id' => $organization->id, 'channel' => Channel::Gmail, 'beneficiary_id' => $beneficiary->id,
    ]);

    expect($organization->acceptsGmailFrom($author))->toBeFalse();
    $this->actingAs($author)->postJson("/api/requests/{$request->id}/send")
        ->assertUnprocessable()->assertJsonPath('message', Organization::PENDING_CONTACT_MESSAGE);

    $organization->forceFill(['verified_at' => now(), 'contact_source_url' => 'https://annuaire-local.test/c'])->save();
    expect($organization->fresh()->acceptsGmailFrom($author))->toBeTrue();

    // Mode particulier : l'utilisateur garde le droit d'écrire, depuis son propre Gmail, à l'adresse qu'il a saisie.
    config(['app.mode' => 'particulier']);
    $own = new Organization(['name' => 'Perso', 'domain' => 'perso.test', 'category' => 'other', 'privacy_email' => 'dpo@perso.test']);
    $own->forceFill(['created_by' => $author->id, 'user_created' => true])->save();
    expect($own->acceptsGmailFrom($author))->toBeTrue()
        ->and($own->acceptsGmailFrom(verifiedUser()))->toBeFalse();
})->group('A4.c');

it('[A4.d] signale « à revérifier » un contact vérifié depuis plus de 12 mois', function () {
    $admin = User::factory()->admin()->create(['email_verified_at' => now()]);
    $old = Organization::factory()->create(['domain' => 'ancien.test', 'privacy_email' => 'dpo@ancien.test']);
    $old->forceFill(['verified_at' => now()->subMonths(13)])->save();
    $recent = Organization::factory()->create(['domain' => 'recent.test', 'privacy_email' => 'dpo@recent.test']);
    $recent->forceFill(['verified_at' => now()->subMonths(11)])->save();

    expect($old->needsReverification())->toBeTrue()->and($recent->needsReverification())->toBeFalse();
    $this->actingAs($admin)->getJson('/api/admin/organizations?status=to_reverify')
        ->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $old->id)->assertJsonPath('0.needs_reverification', true);

    config(['team.reverify_contacts_after_months' => 6]);
    expect($recent->needsReverification())->toBeTrue();
})->group('A4.d');

it('[A4.e] organizations:import importe les contacts vérifiés et rejette les lignes sans source ni date', function () {
    $csv = tempnam(sys_get_temp_dir(), 'orgs');
    file_put_contents($csv, implode("\n", [
        'name,domain,category,privacy_email,privacy_form_url,dpo_name,contact_source_url,verified_at',
        'Annuaire A,annuaire-a.test,directory,dpo@annuaire-a.test,,,https://annuaire-a.test/rgpd,2026-11-02',
        'Forum B,forum-b.test,forum,,https://forum-b.test/formulaire,,https://forum-b.test/mentions,2026-10-15',
        'Sans source,sans-source.test,directory,dpo@sans-source.test,,,,2026-11-02',
        'Sans date,sans-date.test,directory,dpo@sans-date.test,,,https://sans-date.test/rgpd,',
        'Sans contact,sans-contact.test,directory,,,,https://sans-contact.test/rgpd,2026-11-02',
    ])."\n");

    $this->artisan('organizations:import', ['file' => $csv])
        ->expectsOutputToContain('2 organisme(s) importé(s), 3 ligne(s) rejetée(s).')
        ->assertFailed();

    expect(Organization::where('domain', 'annuaire-a.test')->sole())
        ->privacy_email->toBe('dpo@annuaire-a.test')
        ->contact_source_url->toBe('https://annuaire-a.test/rgpd')
        ->verified_at->toDateString()->toBe('2026-11-02')
        ->user_created->toBeFalse();
    expect(Organization::where('domain', 'forum-b.test')->sole()->privacy_form_url)->toBe('https://forum-b.test/formulaire')
        ->and(Organization::whereIn('domain', ['sans-source.test', 'sans-date.test', 'sans-contact.test'])->count())->toBe(0);

    unlink($csv);
})->group('A4.e');

it('[A4.f] le seeder ne contient aucun contact inventé', function () {
    $this->seed(OrganizationSeeder::class);

    expect(Organization::count())->toBeGreaterThan(10)
        ->and(Organization::whereNotNull('privacy_email')->orWhereNotNull('privacy_form_url')->orWhereNotNull('dpo_name')->count())->toBe(0)
        ->and(Organization::whereNotNull('verified_at')->count())->toBe(0);
})->group('A4.f');
