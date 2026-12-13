<?php

use App\Models\User;
use Illuminate\Support\Facades\Notification;

it('sonde 3 : un compte anonymisé ne peut pas être réactivé par un admin', function () {
    Notification::fake();
    config([
        'app.mode' => 'structure',
        'retention.agents_inactive_months' => 12,
        'retention.agents_anonymize_after_days' => 30,
    ]);
    $admin = User::factory()->admin()->create(['last_login_at' => now()]);
    $agent = User::factory()->create(['last_login_at' => now()->subMonths(13)]);

    $this->artisan('agents:review-inactive')->assertSuccessful();
    $this->travel(31)->days();
    $this->artisan('agents:review-inactive')->assertSuccessful();
    expect($agent->fresh()->anonymized_at)->not->toBeNull();

    $response = $this->actingAs($admin)->postJson("/api/admin/users/{$agent->id}/reactivate");

    expect($response->status())->toBeIn([403, 404, 409, 422])
        ->and($agent->fresh()->isActive())->toBeFalse();
});
