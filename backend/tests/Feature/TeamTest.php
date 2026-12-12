<?php

use App\Enums\UserRole;
use App\Models\User;

/*
 * Mode structure : rôles admin et agent, désactivation, inscription publique fermée,
 * et toujours au moins un admin actif.
 */

beforeEach(function () {
    config(['app.mode' => 'structure']);
});

it('[A1.a] distingue les rôles admin et agent, agent par défaut', function () {
    $agent = User::factory()->create();
    $admin = User::factory()->admin()->create();

    expect($agent->role)->toBe(UserRole::Agent)
        ->and($agent->isAdmin())->toBeFalse()
        ->and($admin->role)->toBe(UserRole::Admin)
        ->and($admin->isAdmin())->toBeTrue();

    $this->actingAs($admin)->getJson('/api/user')->assertJson(['role' => 'admin']);
})->group('A1.a');

it('[A1.a] réserve la gestion de l\'équipe à l\'admin', function () {
    $agent = User::factory()->create();
    $admin = User::factory()->admin()->create();

    $this->actingAs($agent)->getJson('/api/admin/users')->assertForbidden();
    $this->actingAs($agent)->postJson("/api/admin/users/{$admin->id}/deactivate")->assertForbidden();
    $this->actingAs($agent)->patchJson("/api/admin/users/{$agent->id}", ['role' => 'admin'])->assertForbidden();
    expect($agent->fresh()->role)->toBe(UserRole::Agent);

    $this->actingAs($admin)->getJson('/api/admin/users')->assertOk()->assertJsonCount(2);
})->group('A1.a');

it('[A1.a] laisse l\'admin promouvoir un agent puis le rétrograder', function () {
    $admin = User::factory()->admin()->create();
    $agent = User::factory()->create();

    $this->actingAs($admin)->patchJson("/api/admin/users/{$agent->id}", ['role' => 'admin'])->assertOk()->assertJson(['role' => 'admin']);
    expect($agent->fresh()->role)->toBe(UserRole::Admin);

    $this->actingAs($admin)->patchJson("/api/admin/users/{$agent->id}", ['role' => 'agent'])->assertOk();
    expect($agent->fresh()->role)->toBe(UserRole::Agent);
})->group('A1.a');

it('[A1.b] laisse l\'admin désactiver puis réactiver un agent', function () {
    $admin = User::factory()->admin()->create();
    $agent = User::factory()->create();

    $this->actingAs($admin)->postJson("/api/admin/users/{$agent->id}/deactivate")->assertOk()->assertJson(['active' => false]);
    expect($agent->fresh()->isActive())->toBeFalse();

    $this->actingAs($admin)->postJson("/api/admin/users/{$agent->id}/reactivate")->assertOk()->assertJson(['active' => true]);
    expect($agent->fresh()->isActive())->toBeTrue();
})->group('A1.b');

it('[A1.c] coupe les accès d\'un agent désactivé dès l\'appel suivant, même connecté', function () {
    $admin = User::factory()->admin()->create();
    $agent = User::factory()->create();

    $this->actingAs($agent)->getJson('/api/requests')->assertOk();

    $agent->forceFill(['deactivated_at' => now()])->save();

    $this->actingAs($agent)->getJson('/api/requests')->assertForbidden();
    $this->actingAs($agent)->getJson('/api/user')->assertForbidden();
    $this->assertGuest('web');
})->group('A1.c');

it('[A1.c] refuse la connexion d\'un agent désactivé', function () {
    User::factory()->create(['email' => 'parti@exemple.test', 'deactivated_at' => now()]);

    $this->postJson('/api/login', ['email' => 'parti@exemple.test', 'password' => 'password'])
        ->assertUnprocessable();
    $this->assertGuest('web');
})->group('A1.c');

it('[A1.d] ferme l\'inscription publique en mode structure', function () {
    fromSpa()->postJson('/api/register', [
        'first_name' => 'Camille', 'last_name' => 'Martin', 'email' => 'inconnu@exemple.test',
        'password' => 'un-mot-de-passe-solide', 'password_confirmation' => 'un-mot-de-passe-solide',
    ])->assertForbidden();

    expect(User::where('email', 'inconnu@exemple.test')->exists())->toBeFalse();
    $this->getJson('/api/meta')->assertJson(['registration_open' => false]);
})->group('A1.d');

it('[A1.d] garde l\'inscription ouverte en mode particulier', function () {
    config(['app.mode' => 'particulier']);

    fromSpa()->postJson('/api/register', [
        'first_name' => 'Camille', 'last_name' => 'Martin', 'email' => 'inconnu@exemple.test',
        'password' => 'un-mot-de-passe-solide', 'password_confirmation' => 'un-mot-de-passe-solide',
        'privacy_accepted' => true,
    ])->assertAccepted();
    expect(User::where('email', 'inconnu@exemple.test')->exists())->toBeTrue();
    $this->getJson('/api/meta')->assertJson(['registration_open' => true]);
})->group('A1.d');

it('[A1.e] interdit au dernier admin actif de se rétrograder ou de se désactiver', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->patchJson("/api/admin/users/{$admin->id}", ['role' => 'agent'])->assertUnprocessable();
    $this->actingAs($admin)->postJson("/api/admin/users/{$admin->id}/deactivate")->assertUnprocessable();

    expect($admin->fresh()->role)->toBe(UserRole::Admin)->and($admin->fresh()->isActive())->toBeTrue();
})->group('A1.e');

it('[A1.e] ne compte pas un admin désactivé comme admin actif', function () {
    $admin = User::factory()->admin()->create();
    User::factory()->admin()->create(['deactivated_at' => now()]);

    $this->actingAs($admin)->postJson("/api/admin/users/{$admin->id}/deactivate")->assertUnprocessable();
    expect($admin->fresh()->isActive())->toBeTrue();
})->group('A1.e');

it('[A1.e] laisse un admin se rétrograder s\'il reste un autre admin actif', function () {
    $admin = User::factory()->admin()->create();
    User::factory()->admin()->create();

    $this->actingAs($admin)->patchJson("/api/admin/users/{$admin->id}", ['role' => 'agent'])->assertOk();
    expect($admin->fresh()->role)->toBe(UserRole::Agent);
})->group('A1.e');
