<?php

use App\Enums\EventType;
use App\Enums\RequestStatus;
use App\Jobs\SendErasureRequestJob;
use App\Models\ErasureRequest;
use App\Services\Mail\GmailSender;
use App\Services\Mail\GoogleAccountDisconnectedException;
use App\Services\Mail\MailRejectedException;
use App\Services\Mail\MailSender;
use App\Services\Mail\MailSendingFailedException;
use App\Services\Mail\SmtpSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

/*
 * Erreurs des fournisseurs d'envoi : ce qui est retenté, ce qui coupe l'accès, ce qui est définitif.
 * Gmail : Http::fake (aucune requête ne part). SMTP : transport qui répond par un code choisi.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'services.google.client_id' => 'client-id-de-test',
        'services.google.client_secret' => 'secret-de-test',
    ]);
});

/** Google donne un jeton, puis l'API d'envoi répond $status avec $body. */
function gmailAnswers(int $status, array $body = []): void
{
    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'jeton-acces']),
        'https://gmail.googleapis.com/gmail/v1/users/me/messages/send' => Http::response($body, $status),
    ]);
}

/** Corps d'erreur Gmail tel que l'API le renvoie pour un quota dépassé. */
function gmailRateLimitBody(string $reason, bool $legacy = true): array
{
    return ['error' => $legacy
        ? ['code' => 403, 'message' => 'Rate Limit Exceeded', 'errors' => [['domain' => 'usageLimits', 'reason' => $reason]]]
        : ['code' => 403, 'status' => 'PERMISSION_DENIED', 'details' => [['@type' => 'type.googleapis.com/google.rpc.ErrorInfo', 'reason' => $reason]]]];
}

/** Serveur SMTP qui répond par $code (Symfony lève l'exception avec le code SMTP), ou ne répond pas (0). */
function smtpAnswers(int $code): void
{
    config([
        'services.mail_sender' => 'smtp',
        'mail.default' => 'array',
        'mail.from.address' => 'contact@asso-exemple.test',
        'team.structure_name' => 'Asso Exemple',
    ]);
    app()->forgetInstance(MailSender::class);
    Mail::mailer('array')->setSymfonyTransport(new class($code) extends AbstractTransport
    {
        public function __construct(private int $code)
        {
            parent::__construct();
        }

        protected function doSend(SentMessage $message): void
        {
            throw $this->code === 0
                ? new TransportException('Connexion au serveur SMTP impossible.')
                : new UnexpectedResponseException("Expected response code \"250\" but got code \"{$this->code}\".", $this->code);
        }

        public function __toString(): string
        {
            return 'code://';
        }
    });
}

function gmailDraft(): ErasureRequest
{
    config(['services.mail_sender' => 'gmail']);
    app()->forgetInstance(MailSender::class);

    return ErasureRequest::factory()->for(verifiedUserWithGmail())->create();
}

it('[B2.a] Gmail 403 rateLimitExceeded ou userRateLimitExceeded : nouvel essai, pas révocation', function (string $reason, bool $legacy) {
    gmailAnswers(403, gmailRateLimitBody($reason, $legacy));
    $request = gmailDraft();

    expect(fn () => (new GmailSender)->send($request->user, 'dpo@exemple.test', 'Objet', 'Texte'))
        ->toThrow(MailSendingFailedException::class);

    // Le job relance l'erreur (la file retente plus tard) et le compte Gmail reste connecté.
    $job = new SendErasureRequestJob($request);
    expect(fn () => app()->call([$job, 'handle']))->toThrow(MailSendingFailedException::class);
    expect($request->user->googleAccount()->exists())->toBeTrue()
        ->and($request->fresh()->sending_started_at)->toBeNull()
        ->and($request->fresh()->events()->where('type', EventType::SendFailed)->exists())->toBeFalse()
        ->and($job->tries)->toBeGreaterThan(1);
})->with([
    'rateLimitExceeded (errors)' => ['rateLimitExceeded', true],
    'userRateLimitExceeded (errors)' => ['userRateLimitExceeded', true],
    'userRateLimitExceeded (details)' => ['userRateLimitExceeded', false],
])->group('B2.a');

it('[B2.a] Gmail 429 : nouvel essai', function () {
    gmailAnswers(429, gmailRateLimitBody('rateLimitExceeded'));
    expect(fn () => (new GmailSender)->send(verifiedUserWithGmail(), 'dpo@exemple.test', 'Objet', 'Texte'))
        ->toThrow(MailSendingFailedException::class);
})->group('B2.a');

it('[B2.a] un 403 sans raison de quota (scope retiré) reste une révocation', function () {
    gmailAnswers(403, ['error' => ['code' => 403, 'errors' => [['reason' => 'insufficientPermissions']]]]);
    expect(fn () => (new GmailSender)->send(verifiedUserWithGmail(), 'dpo@exemple.test', 'Objet', 'Texte'))
        ->toThrow(GoogleAccountDisconnectedException::class);
})->group('B2.a');

it('[B2.b] Gmail 401 ou invalid_grant : révocation, compte déconnecté sans nouvel essai', function (string $case) {
    if ($case === '401') {
        gmailAnswers(401, ['error' => ['code' => 401, 'status' => 'UNAUTHENTICATED']]);
    } else {
        Http::fake(['https://oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant'], 400)]);
    }
    $request = gmailDraft();

    $job = new SendErasureRequestJob($request);
    app()->call([$job, 'handle']);

    expect($request->user->googleAccount()->exists())->toBeFalse()
        ->and($request->fresh()->status)->toBe(RequestStatus::Draft)
        ->and($request->fresh()->events()->where('type', EventType::SendFailed)->sole()->payload)
        ->toEqual(['kind' => 'initial', 'reason' => 'google_disconnected']);
})->with(['401', 'invalid_grant'])->group('B2.b');

it('[B2.c] SMTP 5xx : échec définitif, visible dans l\'historique, sans nouvel essai', function (int $code) {
    smtpAnswers($code);
    $request = ErasureRequest::factory()->create();

    expect(fn () => app(MailSender::class)->send($request->user, 'dpo@organisme.test', 'Objet', 'Corps'))
        ->toThrow(MailRejectedException::class);

    // Le job ne relance rien : l'échec est écrit tout de suite, avec le code SMTP seulement.
    app()->call([new SendErasureRequestJob($request), 'handle']);
    expect($request->fresh()->status)->toBe(RequestStatus::Draft)
        ->and($request->fresh()->sending_started_at)->toBeNull()
        ->and($request->fresh()->events()->where('type', EventType::SendFailed)->sole()->payload)
        ->toEqual(['kind' => 'initial', 'reason' => 'smtp_rejected', 'smtp_code' => $code]);
})->with([550, 553, 554])->group('B2.c');

it('[B2.c] SMTP 4xx ou serveur muet : nouvel essai', function (int $code) {
    smtpAnswers($code);
    $request = ErasureRequest::factory()->create();

    $job = new SendErasureRequestJob($request);
    expect(fn () => app()->call([$job, 'handle']))->toThrow(MailSendingFailedException::class);
    expect($request->fresh()->events()->where('type', EventType::SendFailed)->exists())->toBeFalse()
        ->and($request->fresh()->sending_started_at)->toBeNull()
        ->and($job->tries)->toBeGreaterThan(1);
})->with([421, 450, 452, 0])->group('B2.c');

it('[B2.c] SmtpSender est bien le transport testé', function () {
    smtpAnswers(550);

    expect(app(MailSender::class))->toBeInstanceOf(SmtpSender::class);
})->group('B2.c');
