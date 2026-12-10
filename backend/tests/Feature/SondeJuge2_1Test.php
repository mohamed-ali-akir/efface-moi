<?php

use App\Enums\UserRole;
use App\Models\User;

it('[J2.1] empêche le dernier administrateur actif de supprimer son propre compte en mode structure', function () {
    config(['app.mode' => 'structure']);
    $admin = User::factory()->admin()->create();
    // Un administrateur désactivé ne compte pas comme administrateur actif.
    User::factory()->admin()->create(['deactivated_at' => now()]);

    $response = fromSpa()->actingAs($admin)->deleteJson('/api/me', [
        'password' => 'password',
    ]);

    expect($response->status())->toBeIn([403, 409, 422])
        ->and(User::where('role', UserRole::Admin)->whereNull('deactivated_at')->count())->toBeGreaterThanOrEqual(1)
        ->and($admin->fresh())->not->toBeNull();
});
