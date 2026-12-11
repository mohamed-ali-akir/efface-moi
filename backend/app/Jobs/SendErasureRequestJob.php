<?php

namespace App\Jobs;

use App\Enums\Channel;
use App\Enums\EventType;
use App\Enums\RequestStatus;
use App\Enums\SendMethod;
use App\Models\ErasureRequest;
use App\Services\DeadlineCalculator;
use App\Services\LetterGenerator;
use App\Services\Mail\GoogleAccountDisconnectedException;
use App\Services\Mail\MailRejectedException;
use App\Services\Mail\MailSender;
use App\Services\Mail\MailSendingFailedException;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Envoie une demande (ou une relance) par e-mail : Gmail de l'utilisateur ou SMTP de l'instance (MAIL_SENDER).
 *
 * Exécuté par le worker ("php artisan queue:work"), donc hors de la requête HTTP :
 * l'utilisateur n'attend pas la réponse de Google, et en cas d'erreur réseau
 * le job est retenté automatiquement.
 */
class SendErasureRequestJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public const INITIAL = 'initial';

    public const REMINDER = 'reminder';

    /** 3 essais, espacés de 1 min puis 5 min. */
    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    /**
     * Demande (ou compte) supprimée avant que le worker ne traite le job : le modèle ne peut plus
     * être relu depuis la file. Sans cette option, le job échouait sur une ModelNotFoundException
     * et finissait dans failed_jobs ; avec, il est simplement abandonné.
     */
    public bool $deleteWhenMissingModels = true;

    /**
     * SerializesModels (inclus dans Queueable) ne stocke que l'id de la demande dans la file,
     * pas son contenu : aucune donnée personnelle dans la table "jobs".
     */
    public function __construct(
        public ErasureRequest $erasureRequest,
        public string $kind = self::INITIAL,
    ) {
        // Envoi d'une lettre : file « mail », jamais derrière un scan de 10 minutes.
        $this->onQueue('mail');
    }

    /**
     * ShouldBeUnique : un double clic sur "Envoyer" ne met pas deux jobs en file.
     */
    public function uniqueId(): string
    {
        return $this->erasureRequest->id.'-'.$this->kind;
    }

    public function handle(MailSender $sender, DeadlineCalculator $deadlines, LetterGenerator $letters): void
    {
        $request = $this->erasureRequest->fresh(['user.profile', 'user.googleAccount', 'organization']);

        // La demande a pu être supprimée ou envoyée entre-temps.
        if ($request === null || ! $this->stillRelevant($request)) {
            return;
        }

        // Un essai précédent a commencé l'envoi sans pouvoir l'enregistrer (base indisponible juste après
        // l'appel à Gmail, worker arrêté en plein envoi…) : Gmail a peut-être déjà envoyé la lettre.
        // On ne la renvoie surtout pas : l'utilisateur vérifie ses messages envoyés et relance s'il le faut.
        if (! $this->startSending($request)) {
            $this->stopSending($request);
            $request->recordEvent(EventType::SendFailed, ['kind' => $this->kind, 'reason' => 'uncertain']);

            return;
        }

        if ($this->kind === self::REMINDER) {
            $reminder = $letters->reminderFor($request);
            [$subject, $body] = [$reminder->subject, $reminder->body];
        } else {
            [$subject, $body] = [$request->subject, $request->body];
        }

        try {
            $messageId = $sender->send($request->user, $request->organization->privacy_email, $subject, $body);
        } catch (GoogleAccountDisconnectedException) {
            // Inutile de réessayer : il faut que l'utilisateur reconnecte Gmail.
            $this->stopSending($request);
            $request->user->googleAccount?->delete();
            $request->recordEvent(EventType::SendFailed, ['kind' => $this->kind, 'reason' => 'google_disconnected']);

            return;
        } catch (MailRejectedException $exception) {
            // Refus définitif du serveur SMTP : rien n'est parti, et réessayer donnerait le même refus.
            $this->stopSending($request);
            $request->recordEvent(EventType::SendFailed, ['kind' => $this->kind, 'reason' => 'smtp_rejected', 'smtp_code' => $exception->smtpCode]);

            return;
        } catch (MailSendingFailedException $exception) {
            // Gmail a répondu par une erreur : rien n'est parti, le prochain essai peut envoyer.
            $this->stopSending($request);

            throw $exception;
        }

        // Toute autre erreur à partir d'ici laisse le marqueur en place : le prochain essai saura
        // que la lettre est peut-être partie.
        // Mode démo : l'envoi est simulé (FakeSender), et l'historique de la demande le dit.
        $payload = ['channel' => self::channelName(), 'message_id' => $messageId] + (config('app.demo') ? ['simulated' => true] : []);
        DB::transaction(function () use ($request, $payload, $deadlines) {
            if ($this->kind === self::REMINDER) {
                $request->recordEvent(EventType::ReminderSent, $payload);
            } else {
                $sentAt = now();
                // Un e-mail est reçu le jour de l'envoi : le délai court dès maintenant (art. 12.3).
                $request->transitionTo(RequestStatus::Sent, [
                    'sent_at' => $sentAt,
                    'send_method' => SendMethod::Email,
                    'received_at' => $sentAt,
                    'due_at' => $deadlines->initialDueAt($sentAt),
                ], $payload);
            }

            $this->stopSending($request);
        });
    }

    /**
     * Appelé par Laravel quand tous les essais ont échoué.
     */
    public function failed(?Throwable $exception): void
    {
        $request = $this->erasureRequest->fresh();
        if ($request === null) {
            return;
        }

        // Marqueur encore posé : le dernier essai a échoué APRÈS avoir lancé l'envoi.
        $uncertain = $request->sending_started_at !== null;
        $this->stopSending($request);
        $request->recordEvent(EventType::SendFailed, [
            'kind' => $this->kind,
            'reason' => $uncertain ? 'uncertain' : (self::channelName() === 'smtp' ? 'smtp_error' : 'gmail_error'),
        ]);
    }

    /** Canal réel de l'envoi, conservé dans l'historique : SMTP de l'instance ou Gmail de l'utilisateur. */
    private static function channelName(): string
    {
        return config('services.mail_sender') === 'smtp' && ! config('app.demo') ? 'smtp' : 'gmail';
    }

    /**
     * Pose le marqueur « envoi commencé » juste avant l'appel à Gmail. Requête atomique : renvoie false
     * si le marqueur était déjà posé par un essai précédent.
     */
    private function startSending(ErasureRequest $request): bool
    {
        return ErasureRequest::query()
            ->whereKey($request->id)
            ->whereNull('sending_started_at')
            ->update(['sending_started_at' => now()]) === 1;
    }

    private function stopSending(ErasureRequest $request): void
    {
        ErasureRequest::query()->whereKey($request->id)->update(['sending_started_at' => null]);
    }

    /**
     * Le brouillon reste modifiable tant que le worker n'est pas passé : on revérifie qu'il doit toujours
     * partir par Gmail (canal repassé en manuel, organisme changé pour un autre sans adresse fiable…).
     * Même contrôle pour une relance : l'adresse de l'organisme a pu être retirée ou ne plus être fiable
     * depuis la mise en file (sans adresse, l'envoi plantait sur une adresse vide).
     */
    private function stillRelevant(ErasureRequest $request): bool
    {
        $status = $this->kind === self::REMINDER
            ? $request->status === RequestStatus::Overdue
            : $request->isDraft();

        // Compte désactivé entre la mise en file et le passage du worker : rien ne part en son nom.
        return $status
            && $request->user->isActive()
            // Mandat expiré ou révoqué entre la mise en file et l'envoi : rien ne part.
            && $request->mandateRefusal() === null
            && $request->channel === Channel::Gmail
            && $request->organization->acceptsGmailFrom($request->user);
    }
}
