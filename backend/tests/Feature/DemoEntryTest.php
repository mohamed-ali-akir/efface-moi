<?php

use App\Enums\RequestStatus;
use App\Models\ErasureRequest;
use App\Models\User;
use App\Notifications\DeadlinePassed;
use App\Services\Mail\FakeSender;
use App\Services\Mail\MailSender;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

/*
 * Mode démo, vu par un visiteur : entrée sans inscription, envois simulés et visibles,
 * dossier CNIL avec les données fictives, aucun e-mail réel, réglages du compte figés.
 */

beforeEach(function () {
    config(['app.demo' => true]);
    Http::fake();
});

/** Messages réellement remis au transport « array » (MAIL_MAILER=array dans phpunit.xml). */
function mailsActuallySent(): int
{
    return app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()->count();
}

it('entre dans la démo sans inscription ni mot de passe, en créant le compte au besoin', function () {
    $response = fromSpa()->postJson('/api/demo')->assertOk()->assertJsonPath('email', 'demo@example.test');

    $demo = User::where('email', 'demo@example.test')->sole();
    $this->assertAuthenticatedAs($demo, 'web');
    expect($demo->erasureRequests()->count())->toBe(5)
        ->and($response->json())->not->toHaveKey('password');
});

it('réutilise le compte de démo existant sans le réinitialiser', function () {
    $this->artisan('demo:reset')->assertSuccessful();
    $demo = User::where('email', 'demo@example.test')->sole();
    ErasureRequest::factory()->for($demo)->create();

    fromSpa()->postJson('/api/demo')->assertOk();

    expect($demo->erasureRequests()->count())->toBe(6);
});

it('résiste à deux premiers clics simultanés : le second prend le compte créé par le premier', function () {
    /*
     * Course simulée : pendant que cette requête crée le compte, une autre l'a déjà créé.
     * Le faux seeder insère d'abord le compte « de l'autre clic », puis tente de le créer à nouveau,
     * comme le vrai DemoSeeder : la contrainte unique sur users.email refuse ce second compte.
     */
    app()->instance(DemoSeeder::class, new class extends DemoSeeder
    {
        public function __invoke(array $parameters = [])
        {
            User::factory()->create(['email' => 'demo@example.test', 'name' => 'Compte du premier clic']);
            DB::transaction(fn () => User::factory()->create(['email' => 'demo@example.test']));
        }
    });

    fromSpa()->postJson('/api/demo')->assertOk()->assertJsonPath('name', 'Compte du premier clic');

    $demo = User::where('email', 'demo@example.test')->sole();
    $this->assertAuthenticatedAs($demo, 'web');
});

it('limite les entrées en démo à 10 par minute et par adresse IP', function () {
    foreach (range(1, 10) as $i) {
        fromSpa()->postJson('/api/demo')->assertOk();
    }

    fromSpa()->postJson('/api/demo')->assertTooManyRequests();
    // Une autre adresse IP n'est pas bloquée.
    fromSpa()->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->postJson('/api/demo')->assertOk();
});

it("n'existe pas hors mode démo (aucun compte créé, personne connecté)", function () {
    config(['app.demo' => false]);

    fromSpa()->postJson('/api/demo')->assertNotFound();

    $this->assertGuest('web');
    expect(User::count())->toBe(0);
});

it('simule les envois Gmail et les montre dans l\'historique, sans aucun e-mail réel', function () {
    Notification::fake();
    fromSpa()->postJson('/api/demo')->assertOk();
    $demo = User::where('email', 'demo@example.test')->sole();
    $draft = $demo->erasureRequests()->where('status', 'draft')->sole();
    $late = $demo->erasureRequests()->where('status', 'overdue')->sole();
    // Canal Gmail (le canal suggéré dépend du type d'organisme) : c'est l'envoi automatique qui est simulé.
    $draft->update(['channel' => 'gmail']);
    $late->update(['channel' => 'gmail']);

    fromSpa()->postJson("/api/requests/{$draft->id}/send")->assertAccepted();
    fromSpa()->postJson("/api/requests/{$late->id}/reminder")->assertAccepted();

    // L'envoi est enregistré comme une simulation, visible dans la frise de la demande.
    fromSpa()->getJson("/api/requests/{$draft->id}")->assertOk()
        ->assertJsonFragment(['type' => 'sent'])
        ->assertJsonFragment(['simulated' => true]);
    expect($late->events()->where('type', 'reminder_sent')->sole()->payload['simulated'])->toBeTrue()
        ->and(app(MailSender::class))->toBeInstanceOf(FakeSender::class);

    Http::assertNothingSent();
    Notification::assertNothingSent();
    expect(mailsActuallySent())->toBe(0);
});

it("ne laisse partir aucun e-mail de l'application en démo, même si une notification est déclenchée", function () {
    fromSpa()->postJson('/api/demo')->assertOk();
    $demo = User::where('email', 'demo@example.test')->sole();
    $sent = $demo->erasureRequests()->where('status', 'sent')->where('kind', 'erasure')->sole();

    // Délai dépassé détecté par la tâche quotidienne, puis notification envoyée à la main.
    $this->travel(2)->months();
    $this->artisan('requests:check-deadlines')->assertSuccessful();
    $demo->notifyNow(new DeadlinePassed($sent));
    // Nouveau scan (fin de scan notifiée par e-mail hors démo).
    fromSpa()->postJson('/api/scans')->assertAccepted();

    expect($sent->fresh()->status)->toBe(RequestStatus::Overdue)
        ->and(mailsActuallySent())->toBe(0);
});

it('envoie les notifications normalement quand le mode démo est désactivé', function () {
    config(['app.demo' => false]);
    $request = ErasureRequest::factory()->status(RequestStatus::Overdue)->create();

    $request->user->notifyNow(new DeadlinePassed($request));

    expect(mailsActuallySent())->toBe(1);
});

it('génère le dossier de plainte CNIL en PDF avec les données fictives', function () {
    fromSpa()->postJson('/api/demo')->assertOk();
    $late = User::where('email', 'demo@example.test')->sole()->erasureRequests()->where('status', 'overdue')->sole();

    fromSpa()->postJson("/api/requests/{$late->id}/complaint")->assertOk();
    $pdf = fromSpa()->get("/api/requests/{$late->id}/complaint.pdf")->assertOk();

    expect($pdf->headers->get('content-type'))->toBe('application/pdf')
        ->and(substr((string) $pdf->getContent(), 0, 4))->toBe('%PDF')
        ->and($pdf->headers->get('content-disposition'))->toContain('dossier-plainte-cnil');
});

it("ne permet pas au compte de démo de changer d'e-mail ni de mot de passe", function (string $method, string $uri) {
    fromSpa()->postJson('/api/demo')->assertOk();
    $demo = User::where('email', 'demo@example.test')->sole();
    $hash = $demo->password;
    $nouveau = str_repeat('essai-', 3);

    $status = fromSpa()->json($method, $uri, [
        'email' => 'pirate@exemple.test',
        'password' => $nouveau,
        'password_confirmation' => $nouveau,
        'current_password' => 'x',
        'token' => 'x',
        'first_name' => 'Pirate',
        'last_name' => 'Pirate',
    ])->status();

    // Route bloquée en démo (403) ou inexistante (404, 405) : rien n'a changé.
    expect($status)->toBeIn([403, 404, 405]);
    $demo->refresh();
    expect($demo->email)->toBe('demo@example.test')
        ->and($demo->password)->toBe($hash)
        ->and(Hash::check($nouveau, $demo->password))->toBeFalse();
})->with([
    'profil' => ['PUT', '/api/profile'],
    'utilisateur' => ['PUT', '/api/user'],
    'utilisateur (patch)' => ['PATCH', '/api/user'],
    'mot de passe' => ['PUT', '/api/password'],
    'mot de passe oublié' => ['POST', '/api/forgot-password'],
    'nouveau mot de passe' => ['POST', '/api/reset-password'],
    'inscription par-dessus' => ['POST', '/api/register'],
    'suppression du compte' => ['DELETE', '/api/me'],
]);
