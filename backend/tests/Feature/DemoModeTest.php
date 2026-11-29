<?php

use App\Enums\RequestStatus;
use App\Enums\VerificationStatus;
use App\Models\ErasureRequest;
use App\Models\Organization;
use App\Models\User;
use App\Services\Mail\FakeSender;
use App\Services\Mail\MailSender;
use App\Services\Scanner\Scanner;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['app.demo' => true]);
});

it('expose le mode démo et ses identifiants au front', function () {
    $this->getJson('/api/meta')->assertOk()->assertExactJson([
        'demo' => true,
        'demo_credentials' => ['email' => 'demo@example.test', 'password' => 'demo-efface-moi'],
    ]);
});

it('n\'expose aucun identifiant hors démo', function () {
    config(['app.demo' => false]);

    $this->getJson('/api/meta')->assertOk()->assertExactJson(['demo' => false, 'demo_credentials' => null]);
});

it('bloque l\'inscription, le mot de passe oublié, Gmail, le profil et la suppression du compte', function (string $method, string $uri) {
    $user = User::factory()->create();

    fromSpa()->actingAs($user)->json($method, $uri, ['password' => 'password', 'email' => 'x@exemple.test'])
        ->assertForbidden()
        ->assertJsonPath('message', 'Indisponible dans la version de démonstration.');
})->with([
    'inscription' => ['POST', '/api/register'],
    'mot de passe oublié' => ['POST', '/api/forgot-password'],
    'connexion Gmail' => ['GET', '/api/auth/google/redirect'],
    'déconnexion Gmail' => ['DELETE', '/api/google-account'],
    'suppression du compte' => ['DELETE', '/api/me'],
    'modification du profil partagé' => ['PUT', '/api/profile'],
]);

it('n\'envoie jamais réellement, même si Gmail est configuré', function () {
    config(['services.mail_sender' => 'gmail']);
    app()->forgetInstance(MailSender::class);

    expect(app(MailSender::class))->toBeInstanceOf(FakeSender::class);
});

it('scanne uniquement des données fictives, sans réseau', function () {
    Http::fake();
    $user = User::factory()->create();
    $scan = $user->scans()->create(['trigger' => 'manual']);

    app(Scanner::class)->run($scan);

    expect($user->findings()->count())->toBe(4)
        ->and($user->findings()->pluck('domain')->every(fn ($d) => str_ends_with($d, '.example')))->toBeTrue();
    Http::assertNothingSent();
});

it('réinitialise la démo dans un état complet et reproductible', function () {
    Http::fake();

    $this->artisan('demo:reset')->assertSuccessful();
    // Contenu laissé par un visiteur, puis nouvelle réinitialisation.
    $demo = User::where('email', 'demo@example.test')->sole();
    ErasureRequest::factory()->for($demo)->create();
    Organization::factory()->create(['created_by' => $demo->id, 'name' => 'Ajout d\'un visiteur']);
    $this->artisan('demo:reset')->assertSuccessful();

    $demo->refresh();
    $statuses = $demo->erasureRequests()->pluck('status')->map->value->sort()->values()->all();
    expect($statuses)->toBe(['accepted', 'draft', 'overdue', 'sent', 'sent'])
        ->and($demo->erasureRequests()->where('kind', 'access')->count())->toBe(1)
        ->and($demo->findings()->count())->toBe(4)
        ->and($demo->hasVerifiedEmail())->toBeTrue()
        ->and(Organization::where('name', 'Ajout d\'un visiteur')->exists())->toBeFalse();

    // Connexion avec les identifiants affichés sur la page de connexion.
    fromSpa()->postJson('/api/login', ['email' => 'demo@example.test', 'password' => 'demo-efface-moi'])->assertOk();
});

it('envoie une demande de démo sans rien envoyer pour de vrai', function () {
    Http::fake();
    $this->artisan('demo:reset')->assertSuccessful();
    $demo = User::where('email', 'demo@example.test')->sole();
    $draft = $demo->erasureRequests()->where('status', 'draft')->sole();
    $draft->update(['channel' => 'gmail']);

    $this->actingAs($demo)->postJson("/api/requests/{$draft->id}/send")->assertAccepted();

    expect($draft->fresh()->status)->toBe(RequestStatus::Sent);
    Http::assertNothingSent();
});

it("avec --force hors mode démo, n'utilise que les données fictives (aucune vraie recherche)", function () {
    config(['app.demo' => false, 'scanner.search.provider' => 'fake']);
    Http::fake();

    $this->artisan('demo:reset', ['--force' => true])->assertSuccessful();

    Http::assertNothingSent();
    expect(User::where('email', 'demo@example.test')->sole()->findings()->count())->toBe(4);
});

it('refuse de réinitialiser hors mode démo sans --force', function () {
    config(['app.demo' => false]);

    $this->artisan('demo:reset')->assertFailed();
});

it('vérifie un effacement sans lire la page (aucune requête sortante)', function () {
    Http::fake();
    // Un visiteur peut créer une demande vers n'importe quelle adresse, puis la faire « vérifier ».
    $request = ErasureRequest::factory()->status(RequestStatus::Sent)->create(['url' => 'https://site-reel.exemple.test/page']);
    $request->transitionTo(RequestStatus::Accepted);

    // File "sync" dans les tests : le job de vérification s'exécute tout de suite.
    $this->actingAs($request->user)->postJson("/api/requests/{$request->id}/verify")->assertAccepted();

    Http::assertNothingSent();
    expect($request->fresh()->verification)->toBe(VerificationStatus::Cleared)
        ->and($request->checks()->sole()->outcome->value)->toBe('absent');
});

it('garde le profil du compte partagé tel quel', function () {
    $this->artisan('demo:reset')->assertSuccessful();
    $demo = User::where('email', 'demo@example.test')->sole();

    fromSpa()->actingAs($demo)->putJson('/api/profile', ['first_name' => 'Texte', 'last_name' => 'Laissé par un visiteur'])
        ->assertForbidden();

    expect($demo->profile->fresh()->last_name)->toBe('Démo');
});

it('réinitialise la démo toutes les heures', function () {
    // routes/console.php est lu au démarrage (hors démo dans les tests) : on le relit en mode démo.
    require base_path('routes/console.php');

    $reset = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains((string) $event->command, 'demo:reset'));

    expect($reset)->not->toBeNull()
        ->and($reset->expression)->toBe('0 * * * *');
});
