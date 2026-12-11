<?php

use App\Enums\UserRole;
use App\Models\User;

it('[J4.4] ne compte pas un admin dont l\'e-mail n\'est pas vérifié comme autre admin actif capable d\'administrer l\'instance', function () {
    config(['app.mode' => 'structure']);

    $verifiedAdmin = User::factory()->admin()->create(['email_verified_at' => now()]);
    $unverifiedAdmin = User::factory()->admin()->unverified()->create();

    // L'admin non vérifié est refusé par le middleware "verified" sur toutes les routes /api/admin/*.
    $this->actingAs($unverifiedAdmin)->getJson('/api/admin/users')->assertForbidden();

    // Le dernier admin vérifié ne doit pouvoir ni se rétrograder ni se désactiver.
    $demote = $this->actingAs($verifiedAdmin)
        ->patchJson("/api/admin/users/{$verifiedAdmin->id}", ['role' => 'agent']);

    expect($demote->status())->toBeIn([409, 422])
        ->and($verifiedAdmin->fresh()->role)->toBe(UserRole::Admin);

    $deactivate = $this->actingAs($verifiedAdmin)
        ->postJson("/api/admin/users/{$verifiedAdmin->id}/deactivate");

    expect($deactivate->status())->toBeIn([409, 422])
        ->and($verifiedAdmin->fresh()->isActive())->toBeTrue();
});
