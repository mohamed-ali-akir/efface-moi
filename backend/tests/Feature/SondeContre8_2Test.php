<?php

use App\Models\User;
use Illuminate\Support\Facades\Notification;

it('sonde C8.2 : un compte d\'administrateur désactivé depuis 13 mois est signalé puis anonymisé, comme le dit le registre', function () {
    Notification::fake();
    config(['app.mode' => 'structure', 'retention.agents_inactive_months' => 12, 'retention.agents_anonymize_after_days' => 30]);
    User::factory()->admin()->create(['last_login_at' => now()]);
    $former = User::factory()->admin()->create(['last_login_at' => now()->subMonths(14), 'deactivated_at' => now()->subMonths(13)]);

    $this->artisan('agents:review-inactive')->assertSuccessful();
    $this->travel(31)->days();
    $this->artisan('agents:review-inactive')->assertSuccessful();

    $fresh = $former->fresh();
    expect($fresh->anonymized_at)->not->toBeNull('admin désactivé depuis 13 mois : nom et e-mail toujours en clair ('.$fresh->email.')');
});
