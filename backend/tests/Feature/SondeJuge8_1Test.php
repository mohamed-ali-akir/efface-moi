<?php

use App\Enums\RequestStatus;
use App\Models\Beneficiary;
use App\Models\ErasureRequest;
use App\Models\Mandate;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

it('n\'inscrit jamais « Agent anonymisé » comme mandataire lorsqu\'un admin reprend les demandes d\'un agent anonymisé', function () {
    Storage::fake('local');
    Notification::fake();
    $this->travelTo(Carbon::create(2026, 12, 12, 9, 0));

    config([
        'app.mode' => 'structure',
        'services.mail_sender' => 'smtp',
        'mail.from.address' => 'contact@asso-exemple.test',
        'team.structure_name' => 'Asso Exemple',
        'retention.agents_inactive_months' => 12,
        'retention.agents_anonymize_after_days' => 30,
    ]);

    $admin = User::factory()->admin()->create(['email_verified_at' => now(), 'last_login_at' => now()]);
    $admin->profile->update(['first_name' => 'Claire', 'last_name' => 'Admin']);

    $agent = User::factory()->create(['email_verified_at' => now(), 'last_login_at' => now()->subMonths(13)]);
    $beneficiary = Beneficiary::factory()->for($agent)->create(['first_name' => 'Nadia', 'last_name' => 'Benali']);
    Mandate::store(
        $beneficiary,
        UploadedFile::fake()->createWithContent('mandat.pdf', "%PDF-1.4\n%%EOF\n"),
        '2026-12-01',
        '2027-12-01',
    );

    $draft = ErasureRequest::factory()->for($agent)->manual()->create(['beneficiary_id' => $beneficiary->id]);
    $overdue = ErasureRequest::factory()->for($agent)->manual()
        ->status(RequestStatus::Overdue, '-40 days', '-5 days')
        ->create(['beneficiary_id' => $beneficiary->id]);

    $this->artisan('agents:review-inactive')->assertSuccessful();
    $this->travel(31)->days();
    $this->artisan('agents:review-inactive')->assertSuccessful();
    expect($agent->fresh()->anonymized_at)->not->toBeNull();

    // L'admin actif reprend les demandes de l'agent anonymisé (ErasureRequestPolicy::owns).
    $patched = $this->actingAs($admin)->patchJson("/api/requests/{$draft->id}", [
        'identity_block' => true,
        'regenerate_letter' => true,
    ]);
    if ($patched->status() !== 409) {
        $patched->assertOk();
        expect((string) $patched->json('body'))
            ->not->toContain('Agent anonymisé')
            ->toContain('en vertu d\'un mandat');
    }

    $shown = $this->actingAs($admin)->getJson("/api/requests/{$overdue->id}")->assertOk();
    expect((string) $shown->json('reminder.body'))
        ->not->toContain('Agent anonymisé')
        ->toContain('en vertu d\'un mandat');
});
