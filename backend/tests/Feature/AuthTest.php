<?php

use App\Models\User;
use App\Notifications\VerifyEmail;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

it('inscrit un utilisateur, crée son profil chiffré et envoie le lien de vérification', function () {
    Notification::fake();

    fromSpa()->postJson('/api/register', [
        'first_name' => 'Camille',
        'last_name' => 'Martin',
        'email' => 'camille@exemple.test',
        'password' => 'motdepasse-solide',
        'password_confirmation' => 'motdepasse-solide',
    ])->assertAccepted()->assertJsonMissingPath('email');

    $user = User::where('email', 'camille@exemple.test')->firstOrFail();
    expect($user->profile->first_name)->toBe('Camille');
    // En base, le prénom est chiffré : on ne le retrouve pas en clair.
    expect(DB::table('profiles')->value('first_name'))->not->toBe('Camille');

    Notification::assertSentTo($user, VerifyEmail::class);
    // Pas de session ouverte : la réponse doit être la même que pour une adresse déjà prise (OWASP-F4).
    $this->assertGuest();
});

it('refuse une inscription invalide', function () {
    fromSpa()->postJson('/api/register', ['email' => 'pas-un-email', 'password' => 'court'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['first_name', 'last_name', 'email', 'password']);
});

it('refuse à l\'inscription un mot de passe présent dans une fuite connue', function () {
    $hash = strtoupper(sha1('motdepasse-solide'));
    // Have I Been Pwned ne reçoit que le début de l'empreinte et renvoie les fins connues.
    Http::fake(['api.pwnedpasswords.com/range/'.substr($hash, 0, 5) => Http::response(substr($hash, 5).':42')]);

    fromSpa()->postJson('/api/register', [
        'first_name' => 'Camille',
        'last_name' => 'Martin',
        'email' => 'camille@exemple.test',
        'password' => 'motdepasse-solide',
        'password_confirmation' => 'motdepasse-solide',
    ])->assertUnprocessable()
        ->assertJsonPath('errors.password.0', 'Ce mot de passe apparaît dans une fuite de données connue. Choisissez-en un autre.');

    Http::assertSent(fn (HttpRequest $r) => ! str_contains($r->url(), 'motdepasse') && ! str_contains($r->url(), $hash));
    expect(User::count())->toBe(0);
});

it('connecte un utilisateur avec les bons identifiants', function () {
    $user = User::factory()->create();

    fromSpa()->postJson('/api/login', ['email' => $user->email, 'password' => 'password'])
        ->assertOk()
        ->assertJson(['id' => $user->id]);

    $this->assertAuthenticatedAs($user);
});

it('refuse un mauvais mot de passe', function () {
    $user = User::factory()->create();

    fromSpa()->postJson('/api/login', ['email' => $user->email, 'password' => 'mauvais'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');

    $this->assertGuest();
});

it('renvoie l\'utilisateur connecté', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->getJson('/api/user')
        ->assertOk()
        ->assertJson(['email' => $user->email, 'email_verified' => true, 'google_email' => null]);
});

it('refuse /api/user à un invité', function () {
    $this->getJson('/api/user')->assertUnauthorized();
});

it('déconnecte l\'utilisateur', function () {
    $user = User::factory()->create();

    fromSpa()->actingAs($user)->postJson('/api/logout')->assertNoContent();

    $this->assertGuest('web');
});

it('vérifie l\'adresse e-mail via le lien signé', function () {
    $user = User::factory()->unverified()->create();
    $url = (new VerifyEmail)->verificationUrl($user);

    $this->get($url)->assertRedirect('/?verified=1');

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
});

it('refuse un lien de vérification falsifié', function () {
    $user = User::factory()->unverified()->create();

    $this->get('/api/email/verify/'.$user->id.'/'.sha1($user->email))->assertForbidden();

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('renvoie les erreurs de validation en français', function () {
    fromSpa()->postJson('/api/register', [])
        ->assertUnprocessable()
        ->assertJsonPath('errors.first_name.0', 'Le champ prénom est obligatoire.');
});

it('limite les tentatives de connexion avec un message en français', function () {
    foreach (range(1, 6) as $attempt) {
        fromSpa()->postJson('/api/login', ['email' => 'x@exemple.test', 'password' => 'mauvais']);
    }

    fromSpa()->postJson('/api/login', ['email' => 'x@exemple.test', 'password' => 'mauvais'])
        ->assertTooManyRequests()
        ->assertJsonPath('message', 'Trop de tentatives. Réessayez dans quelques minutes.');
});

it('compte les tentatives séparément pour chaque formulaire', function () {
    foreach (range(1, 7) as $attempt) {
        fromSpa()->postJson('/api/login', ['email' => 'x@exemple.test', 'password' => 'mauvais']);
    }

    // La connexion est bloquée, mais pas le formulaire « mot de passe oublié ».
    fromSpa()->postJson('/api/login', ['email' => 'x@exemple.test', 'password' => 'mauvais'])->assertTooManyRequests();
    fromSpa()->postJson('/api/forgot-password', ['email' => 'x@exemple.test'])->assertOk();
});

it('limite aussi les tentatives sur un même compte quand l\'adresse IP change à chaque essai', function () {
    $user = User::factory()->create();

    foreach (range(1, 6) as $attempt) {
        fromSpa()->withServerVariables(['REMOTE_ADDR' => "203.0.113.{$attempt}"])
            ->postJson('/api/login', ['email' => $user->email, 'password' => 'mauvais']);
    }

    // Septième essai depuis une IP jamais vue : bloqué quand même, même avec le bon mot de passe.
    fromSpa()->withServerVariables(['REMOTE_ADDR' => '203.0.113.99'])
        ->postJson('/api/login', ['email' => strtoupper($user->email), 'password' => 'password'])
        ->assertTooManyRequests();
    // Un autre compte depuis cette même IP reste accessible.
    fromSpa()->withServerVariables(['REMOTE_ADDR' => '203.0.113.99'])
        ->postJson('/api/login', ['email' => User::factory()->create()->email, 'password' => 'password'])
        ->assertOk();
});

it('limite le nombre de requêtes d\'un utilisateur connecté', function () {
    $user = User::factory()->create();

    foreach (range(1, 120) as $request) {
        $this->actingAs($user)->getJson('/api/user')->assertOk();
    }

    $this->actingAs($user)->getJson('/api/user')->assertTooManyRequests();
    // Le compteur est propre à chaque compte.
    $this->actingAs(User::factory()->create())->getJson('/api/user')->assertOk();
});

it('limite les téléchargements (export JSON et PDF de plainte)', function () {
    $user = User::factory()->create();

    foreach (range(1, 10) as $download) {
        $this->actingAs($user)->get('/api/me/export')->assertOk();
    }

    $this->actingAs($user)->get('/api/me/export')->assertTooManyRequests();
});

it('refuse proprement (422, pas 500) un e-mail envoyé sous forme de tableau', function (string $uri) {
    fromSpa()->postJson($uri, ['email' => ['camille@exemple.test'], 'password' => 'password'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');
})->with(['/api/login', '/api/register', '/api/forgot-password', '/api/reset-password']);

it('renvoie vers la page de connexion un lien ouvert par le navigateur sans session', function (string $uri) {
    fromSpa()->get($uri)->assertRedirect('/login');
})->with(['/api/auth/google/redirect', '/api/auth/google/callback', '/api/me/export', '/api/requests/1/complaint.pdf']);

it('garde le 401 JSON pour les appels du front sans session', function () {
    fromSpa()->getJson('/api/me/export')->assertUnauthorized();
    fromSpa()->getJson('/api/user')->assertUnauthorized();
});
