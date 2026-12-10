<?php

use App\Enums\UserRole;
use App\Models\Invitation;
use App\Models\User;
use App\Notifications\InvitationSent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

/*
 * Mode structure : un admin invite les agents par un lien à usage unique, qui expire.
 * Le jeton n'est stocké qu'haché : la base seule ne permet pas d'accepter une invitation.
 */

beforeEach(function () {
    config(['app.mode' => 'structure']);
    Carbon::setTestNow('2026-12-10 10:00:00');
});

function invite(User $admin, string $email = 'nouvel.agent@exemple.test', string $role = 'agent'): string
{
    Notification::fake();
    test()->actingAs($admin)->postJson('/api/admin/invitations', ['email' => $email, 'role' => $role])->assertCreated();

    $url = null;
    Notification::assertSentOnDemand(InvitationSent::class, function (InvitationSent $n) use (&$url) {
        $url = $n->url;

        return true;
    });

    return basename((string) parse_url((string) $url, PHP_URL_PATH));
}

function acceptPayload(): array
{
    return ['first_name' => 'Camille', 'last_name' => 'Martin', 'password' => 'un-mot-de-passe-solide', 'password_confirmation' => 'un-mot-de-passe-solide'];
}

it('[A1.b] laisse un admin inviter un agent par un lien envoyé par e-mail, jeton stocké haché', function () {
    $admin = User::factory()->admin()->create();
    $token = invite($admin);

    $invitation = Invitation::sole();
    expect(strlen($token))->toBeGreaterThanOrEqual(40)
        ->and($invitation->token_hash)->toBe(hash('sha256', $token))
        ->and($invitation->token_hash)->not->toBe($token)
        ->and($invitation->expires_at->toDateTimeString())->toBe('2026-12-17 10:00:00');

    $this->getJson("/api/invitations/{$token}")->assertOk()->assertJson(['email' => 'nouvel.agent@exemple.test', 'role' => 'agent']);
})->group('A1.b');

it('[A1.b] crée le compte agent à l\'acceptation, connecté et e-mail vérifié', function () {
    $token = invite(User::factory()->admin()->create());

    fromSpa()->postJson("/api/invitations/{$token}/accept", acceptPayload())->assertCreated();

    $agent = User::where('email', 'nouvel.agent@exemple.test')->sole();
    expect($agent->role)->toBe(UserRole::Agent)
        ->and($agent->hasVerifiedEmail())->toBeTrue()
        ->and($agent->profile->first_name)->toBe('Camille');
    $this->assertAuthenticatedAs($agent, 'web');
})->group('A1.b');

it('[A1.b] refuse un lien d\'invitation déjà utilisé', function () {
    $token = invite(User::factory()->admin()->create());
    fromSpa()->postJson("/api/invitations/{$token}/accept", acceptPayload())->assertCreated();

    $this->postJson("/api/invitations/{$token}/accept", acceptPayload())->assertNotFound();
    $this->getJson("/api/invitations/{$token}")->assertNotFound();
    expect(User::where('email', 'nouvel.agent@exemple.test')->count())->toBe(1);
})->group('A1.b');

it('[A1.b] refuse un lien d\'invitation expiré', function () {
    $token = invite(User::factory()->admin()->create());

    Carbon::setTestNow('2026-12-17 10:00:01');
    $this->getJson("/api/invitations/{$token}")->assertStatus(410);
    $this->postJson("/api/invitations/{$token}/accept", acceptPayload())->assertStatus(410);
    expect(User::where('email', 'nouvel.agent@exemple.test')->exists())->toBeFalse();
})->group('A1.b');

it('[A1.b] refuse un jeton inconnu', function () {
    $this->getJson('/api/invitations/'.str_repeat('a', 64))->assertNotFound();
})->group('A1.b');

it('[A1.b] interdit à un agent d\'inviter', function () {
    Notification::fake();
    $this->actingAs(User::factory()->create())
        ->postJson('/api/admin/invitations', ['email' => 'x@exemple.test', 'role' => 'admin'])
        ->assertForbidden();
    expect(Invitation::count())->toBe(0);
    Notification::assertNothingSent();
})->group('A1.b');

it('[A1.b] refuse d\'inviter une adresse qui a déjà un compte', function () {
    Notification::fake();
    $admin = User::factory()->admin()->create();
    User::factory()->create(['email' => 'deja@exemple.test']);

    $this->actingAs($admin)->postJson('/api/admin/invitations', ['email' => 'deja@exemple.test', 'role' => 'agent'])
        ->assertUnprocessable()->assertJsonValidationErrors('email');
})->group('A1.b');
