<?php

use App\Models\Beneficiary;
use App\Models\Mandate;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

it('sonde 5 : le dossier d\'un usager suivi par un agent anonymisé reste gérable (révocation du mandat, effacement)', function () {
    Notification::fake();
    Storage::fake(Mandate::DISK);
    config([
        'app.mode' => 'structure',
        'retention.agents_inactive_months' => 12,
        'retention.agents_anonymize_after_days' => 30,
    ]);
    $admin = User::factory()->admin()->create(['last_login_at' => now()]);
    $agent = User::factory()->create(['last_login_at' => now()->subMonths(13)]);
    $beneficiary = Beneficiary::factory()->for($agent)->create();
    $mandate = Mandate::store(
        $beneficiary,
        UploadedFile::fake()->createWithContent('mandat.pdf', "%PDF-1.4\n%%EOF\n"),
        now()->subMonth()->toDateString(),
        now()->addYear()->toDateString(),
    );

    $this->artisan('agents:review-inactive')->assertSuccessful();
    $this->travel(31)->days();
    $this->artisan('agents:review-inactive')->assertSuccessful();
    expect($agent->fresh()->anonymized_at)->not->toBeNull();

    // L'usager retire son mandat puis demande l'effacement de son dossier : quelqu'un doit pouvoir le faire.
    $this->actingAs($admin)
        ->postJson("/api/beneficiaries/{$beneficiary->id}/mandates/{$mandate->id}/revoke")
        ->assertOk();
    $this->actingAs($admin)->deleteJson("/api/beneficiaries/{$beneficiary->id}")->assertNoContent();

    expect(Beneficiary::find($beneficiary->id))->toBeNull()
        ->and(Storage::disk(Mandate::DISK)->exists($mandate->path))->toBeFalse();
});
