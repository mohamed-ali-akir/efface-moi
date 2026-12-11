<?php

use App\Enums\EventType;
use App\Enums\RequestStatus;
use App\Jobs\SendErasureRequestJob;
use App\Models\ErasureRequest;
use App\Models\User;
use App\Services\Mail\MailSender;
use App\Services\Mail\MailSendingFailedException;
use App\Services\Mail\SmtpSender;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Email;

/*
 * Envoi par le SMTP de l'instance : transport "array" (rien ne part) et transport en échec.
 */

beforeEach(function () {
    config([
        'services.mail_sender' => 'smtp',
        'mail.default' => 'array',
        'mail.from.address' => 'contact@asso-exemple.test',
        'mail.from.name' => 'efface-moi',
        'team.structure_name' => 'Asso Exemple',
        'services.smtp_sender.reply_to' => null,
        'services.smtp_sender.copy_agent' => false,
    ]);
    app()->forgetInstance(MailSender::class);
});

/** @return list<Email> */
function smtpOutbox(): array
{
    /** @var ArrayTransport $transport */
    $transport = Mail::mailer('array')->getSymfonyTransport();

    return $transport->messages()->map(fn (SentMessage $m) => $m->getOriginalMessage())->values()->all();
}

/** Transport qui refuse tout, comme un serveur SMTP en panne. */
function failingSmtp(): void
{
    Mail::mailer('array')->setSymfonyTransport(new class extends AbstractTransport
    {
        public int $attempts = 0;

        protected function doSend(SentMessage $message): void
        {
            $this->attempts++;
            throw new TransportException('Connexion au serveur SMTP impossible.');
        }

        public function __toString(): string
        {
            return 'failing://';
        }
    });
}

function smtpDraft(string $email = 'agent@asso-exemple.test'): ErasureRequest
{
    $agent = User::factory()->create(['email' => $email, 'email_verified_at' => now()]);

    return ErasureRequest::factory()->for($agent)->create();
}

it('[A3.a] SmtpSender implémente MailSender et est choisi par MAIL_SENDER=smtp', function () {
    expect(app(MailSender::class))->toBeInstanceOf(SmtpSender::class);

    $id = app(MailSender::class)->send(User::factory()->create(), 'dpo@organisme.test', 'Objet', 'Corps de la lettre');

    expect(smtpOutbox())->toHaveCount(1)
        ->and(smtpOutbox()[0]->getTo()[0]->getAddress())->toBe('dpo@organisme.test')
        ->and(smtpOutbox()[0]->getSubject())->toBe('Objet')
        ->and(smtpOutbox()[0]->getTextBody())->toBe('Corps de la lettre')
        ->and($id)->toEndWith('@asso-exemple.test');
})->group('A3.a');

it('[A3.b] envoie depuis l\'adresse de la structure, avec Reply-To et copie à l\'agent si configurés', function () {
    $agent = User::factory()->create(['email' => 'agent@asso-exemple.test']);

    app(MailSender::class)->send($agent, 'dpo@organisme.test', 'Objet', 'Corps');
    $plain = smtpOutbox()[0];
    expect($plain->getFrom()[0]->getAddress())->toBe('contact@asso-exemple.test')
        ->and($plain->getFrom()[0]->getName())->toBe('Asso Exemple')
        ->and($plain->getReplyTo())->toBe([])
        ->and($plain->getCc())->toBe([]);

    config(['services.smtp_sender.reply_to' => 'reponses@asso-exemple.test', 'services.smtp_sender.copy_agent' => true]);
    app(MailSender::class)->send($agent, 'dpo@organisme.test', 'Objet', 'Corps');
    $full = smtpOutbox()[1];
    expect($full->getReplyTo()[0]->getAddress())->toBe('reponses@asso-exemple.test')
        ->and($full->getCc()[0]->getAddress())->toBe('agent@asso-exemple.test')
        ->and($full->getFrom()[0]->getAddress())->toBe('contact@asso-exemple.test');
})->group('A3.b');

it('[A3.c] conserve le Message-ID envoyé dans l\'historique de la demande', function () {
    $request = smtpDraft();

    SendErasureRequestJob::dispatchSync($request);

    $sent = $request->fresh()->events()->where('type', EventType::Sent)->sole();
    $header = smtpOutbox()[0]->getHeaders()->get('Message-ID')->getBodyAsString();
    expect($request->fresh()->status)->toBe(RequestStatus::Sent)
        ->and($sent->payload['channel'])->toBe('smtp')
        ->and('<'.$sent->payload['message_id'].'>')->toBe($header);
})->group('A3.c');

it('[A3.d] une erreur SMTP lève une erreur retentable, puis l\'historique affiche « envoi échoué »', function () {
    failingSmtp();
    $request = smtpDraft();

    expect(fn () => app(MailSender::class)->send($request->user, 'dpo@organisme.test', 'Objet', 'Corps'))
        ->toThrow(MailSendingFailedException::class);

    // Le job relance l'exception (nouvel essai par la file), sans laisser le marqueur « envoi commencé ».
    $job = new SendErasureRequestJob($request);
    expect(fn () => app()->call([$job, 'handle']))->toThrow(MailSendingFailedException::class);
    expect($request->fresh()->sending_started_at)->toBeNull()
        ->and($request->fresh()->status)->toBe(RequestStatus::Draft)
        ->and($job->tries)->toBeGreaterThan(1);

    // Tous les essais épuisés : l'échec est écrit dans l'historique, jamais silencieux.
    $job->failed(new MailSendingFailedException('x'));
    expect($request->fresh()->events()->where('type', EventType::SendFailed)->sole()->payload)
        ->toEqual(['kind' => 'initial', 'reason' => 'smtp_error']);
})->group('A3.d');

it('[A3.e] canal choisi par configuration : en SMTP, pas besoin de Gmail ; en Gmail, le compte reste exigé', function () {
    $request = smtpDraft();

    $this->actingAs($request->user)->postJson("/api/requests/{$request->id}/send")->assertAccepted();
    expect(smtpOutbox())->toHaveCount(1);
    $this->getJson('/api/meta')->assertJsonPath('sender', ['channel' => 'smtp', 'address' => 'contact@asso-exemple.test']);

    config(['services.mail_sender' => 'gmail']);
    $other = smtpDraft('autre.agent@asso-exemple.test');
    $this->actingAs($other->user)->postJson("/api/requests/{$other->id}/send")
        ->assertUnprocessable()->assertJsonPath('message', 'Connectez votre compte Gmail dans les paramètres avant d\'envoyer.');
    $this->getJson('/api/meta')->assertJsonPath('sender', ['channel' => 'gmail', 'address' => null]);
})->group('A3.e');

it('[A3.f] applique les quotas quotidiens configurés par instance : par agent et pour toute la structure', function () {
    config(['services.daily_send_limit' => 2, 'services.daily_send_limit_instance' => 3]);
    $first = User::factory()->create(['email_verified_at' => now()]);
    $second = User::factory()->create(['email_verified_at' => now()]);
    $send = fn (User $user) => $this->actingAs($user)->postJson('/api/requests/'.ErasureRequest::factory()->for($user)->create()->id.'/send');

    $send($first)->assertAccepted();
    $send($first)->assertAccepted();
    $send($first)->assertTooManyRequests()->assertJsonPath('message', 'Limite de 2 envois par jour atteinte. Réessayez demain.');

    $send($second)->assertAccepted();
    $send($second)->assertTooManyRequests()->assertJsonPath('message', 'Limite de 3 envois par jour atteinte pour la structure. Réessayez demain.');

    expect(smtpOutbox())->toHaveCount(3);
})->group('A3.f');
