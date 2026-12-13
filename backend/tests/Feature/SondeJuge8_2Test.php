<?php

use App\Enums\UserRole;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

it('supprime aussi les invitations associées à l\'adresse e-mail lorsqu\'un agent efface son compte via DELETE /api/me', function () {
    config(['app.mode' => 'structure']);
    Notification::fake();
    Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);

    $admin = User::factory()->admin()->create(['email_verified_at' => now()]);
    [, $token] = Invitation::issue('agent.invite@asso-exemple.test', UserRole::Agent, $admin);

    fromSpa()->postJson("/api/invitations/{$token}/accept", [
        'first_name' => 'Lina',
        'last_name' => 'Martin',
        'password' => 'mot-de-passe-solide-42',
        'password_confirmation' => 'mot-de-passe-solide-42',
    ])->assertCreated();

    $agent = User::where('email', 'agent.invite@asso-exemple.test')->sole();

    fromSpa()->actingAs($agent)->deleteJson('/api/me', [
        'password' => 'mot-de-passe-solide-42',
    ])->assertNoContent();

    expect(User::find($agent->id))->toBeNull()
        ->and(Invitation::all()->contains(fn (Invitation $i) => mb_strtolower($i->email) === 'agent.invite@asso-exemple.test'))
        ->toBeFalse('L\'adresse e-mail d\'un compte supprimé ne doit plus subsister dans la table invitations.');
});
