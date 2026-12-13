<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Notification;

it('empêche la commande team:admin de réactiver ou promouvoir un compte d\'agent anonymisé', function () {
    Notification::fake();
    $this->travelTo(now()->setDate(2026, 12, 12)->setTime(9, 0));
    config([
        'app.mode' => 'structure',
        'retention.agents_inactive_months' => 12,
        'retention.agents_anonymize_after_days' => 30,
    ]);

    User::factory()->admin()->create(['email_verified_at' => now(), 'last_login_at' => now()]);
    $agent = User::factory()->create([
        'email' => 'ancien@asso.test',
        'email_verified_at' => now(),
        'last_login_at' => now()->subMonths(13),
    ]);

    $this->artisan('agents:review-inactive')->assertSuccessful();
    $this->travel(31)->days();
    $this->artisan('agents:review-inactive')->assertSuccessful();

    $anonymized = $agent->fresh();
    expect($anonymized->anonymized_at)->not->toBeNull();

    $this->artisan('team:admin', ['email' => $anonymized->email])->assertFailed();

    $after = $agent->fresh();
    expect($after->isActive())->toBeFalse()
        ->and($after->role)->toBe(UserRole::Agent)
        ->and(User::operationalAdmins()->whereKey($after->id)->exists())->toBeFalse();
});
