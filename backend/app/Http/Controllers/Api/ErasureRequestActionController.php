<?php

namespace App\Http\Controllers\Api;

use App\Enums\Channel;
use App\Enums\EventType;
use App\Enums\RequestStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\MarkSentRequest;
use App\Http\Requests\RecordReceptionRequest;
use App\Http\Requests\StoreResponseRequest;
use App\Http\Resources\ErasureRequestResource;
use App\Jobs\SendErasureRequestJob;
use App\Jobs\VerifyErasureJob;
use App\Models\ErasureRequest;
use App\Models\User;
use App\Services\DeadlineCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use LogicException;

/**
 * Actions qui font avancer une demande dans la machine à états.
 * Chaque changement de statut passe par $erasureRequest->transitionTo().
 */
class ErasureRequestActionController extends Controller
{
    /**
     * Canal gmail : met le job en file. Le statut passera à "sent" quand le worker aura envoyé.
     */
    public function send(Request $request, ErasureRequest $erasureRequest): JsonResponse
    {
        abort_unless($erasureRequest->isDraft(), 409, 'Cette demande a déjà été envoyée.');
        abort_unless($erasureRequest->channel === Channel::Gmail, 409, 'Cette demande est à envoyer vous-même (canal manuel).');
        $this->ensureMandate($erasureRequest);
        $this->ensureOwnerActive($erasureRequest);
        $this->ensureCanSendByEmail($request->user(), $erasureRequest);

        SendErasureRequestJob::dispatch($erasureRequest);

        // 202 Accepted : la demande est prise en compte, mais pas encore traitée.
        return $this->detail($erasureRequest)->response()->setStatusCode(202);
    }

    /**
     * Canal manual : l'utilisateur confirme qu'il a envoyé la lettre lui-même.
     */
    public function markSent(MarkSentRequest $request, ErasureRequest $erasureRequest, DeadlineCalculator $deadlines): ErasureRequestResource
    {
        abort_unless($erasureRequest->channel === Channel::Manual, 409, 'Cette demande s\'envoie depuis Gmail.');
        $this->ensureMandate($erasureRequest);

        $sentAt = $request->filled('sent_at') ? Carbon::parse($request->input('sent_at')) : now();
        $method = $request->sendMethod();
        // Le délai court à compter de la réception (art. 12.3) : inconnue tant qu'un courrier n'a pas d'accusé.
        $receivedAt = match (true) {
            $method->receivedOnSending() => $sentAt,
            $request->filled('received_at') => Carbon::parse($request->input('received_at')),
            default => null,
        };

        $erasureRequest->transitionTo(RequestStatus::Sent, [
            'sent_at' => $sentAt,
            'send_method' => $method,
            'received_at' => $receivedAt,
            'due_at' => $receivedAt === null ? null : $deadlines->initialDueAt($receivedAt),
        ], ['channel' => 'manual', 'send_method' => $method->value]);

        return $this->detail($erasureRequest);
    }

    /**
     * Courrier : l'utilisateur saisit la date de l'accusé de réception, qui fait courir le délai.
     */
    public function reception(RecordReceptionRequest $request, ErasureRequest $erasureRequest, DeadlineCalculator $deadlines): ErasureRequestResource
    {
        abort_unless($erasureRequest->awaitsReceptionDate(), 409, 'La date de réception de cette demande est déjà connue.');
        $receivedAt = $request->receivedAt();

        DB::transaction(function () use ($erasureRequest, $receivedAt, $deadlines) {
            $erasureRequest->forceFill([
                'received_at' => $receivedAt,
                // Prolongation déjà annoncée : 3 mois depuis la réception, sinon 1 mois (art. 12.3).
                'due_at' => $erasureRequest->status === RequestStatus::Extended
                    ? $deadlines->extendedDueAt($receivedAt)
                    : $deadlines->initialDueAt($receivedAt),
            ])->save();
            $erasureRequest->recordEvent(EventType::ReceptionRecorded, ['received_at' => $receivedAt->toDateString()]);
        });

        return $this->detail($erasureRequest);
    }

    /**
     * Relance quand le délai est dépassé. Ne change pas le statut : ajoute un événement.
     */
    public function reminder(Request $request, ErasureRequest $erasureRequest): JsonResponse
    {
        abort_unless($erasureRequest->status === RequestStatus::Overdue, 409, 'Une relance n\'est possible qu\'une fois le délai dépassé.');
        $this->ensureMandate($erasureRequest);

        if ($erasureRequest->channel === Channel::Gmail) {
            $this->ensureOwnerActive($erasureRequest);
            $this->ensureCanSendByEmail($request->user(), $erasureRequest);
            SendErasureRequestJob::dispatch($erasureRequest, SendErasureRequestJob::REMINDER);

            return $this->detail($erasureRequest)->response()->setStatusCode(202);
        }

        // Canal manuel : l'utilisateur a copié le texte de relance et l'a envoyé lui-même.
        $erasureRequest->recordEvent(EventType::ReminderSent, ['channel' => 'manual']);

        return $this->detail($erasureRequest)->response();
    }

    /**
     * L'utilisateur saisit la réponse reçue (l'app ne lit pas sa boîte Gmail).
     */
    public function response(StoreResponseRequest $request, ErasureRequest $erasureRequest, DeadlineCalculator $deadlines): ErasureRequestResource
    {
        $payload = array_filter(['note' => $request->input('note')]);

        match ($request->string('outcome')->toString()) {
            'accepted' => $erasureRequest->transitionTo(RequestStatus::Accepted, [], $payload),
            'refused' => $erasureRequest->transitionTo(RequestStatus::Refused, [], $payload),
            // Prolongation annoncée : le délai passe à 3 mois après la réception (art. 12.3). Courrier sans
            // date de réception : pas d'échéance tant qu'elle n'est pas saisie (calculée alors par reception()).
            'extended' => $erasureRequest->transitionTo(RequestStatus::Extended, [
                'due_at' => $erasureRequest->received_at === null ? null : $deadlines->extendedDueAt($erasureRequest->received_at),
            ], $payload),
            // Inatteignable : StoreResponseRequest n'accepte que les valeurs ci-dessus.
            default => throw new LogicException('Réponse inconnue.'),
        };

        return $this->detail($erasureRequest);
    }

    public function complaint(ErasureRequest $erasureRequest): ErasureRequestResource
    {
        abort_unless($erasureRequest->canFileComplaint(), 409, "Une plainte n'est possible qu'après un refus, un délai dépassé, ou si les données sont toujours en ligne malgré l'acceptation.");
        $erasureRequest->transitionTo(RequestStatus::Complaint);

        return $this->detail($erasureRequest);
    }

    public function close(ErasureRequest $erasureRequest): ErasureRequestResource
    {
        $erasureRequest->transitionTo(RequestStatus::Closed);

        return $this->detail($erasureRequest);
    }

    /**
     * Vérification manuelle de l'effacement (en file d'attente : la lecture d'une page peut être lente).
     * Une par heure et par demande, pour ne pas solliciter le site de l'organisme.
     */
    public function verify(Request $request, ErasureRequest $erasureRequest): JsonResponse
    {
        // Lecture d'une page extérieure par le serveur : réservée, comme l'envoi et le scanner, aux comptes vérifiés.
        abort_unless($request->user()?->hasVerifiedEmail() === true, 403, 'Vérifiez votre adresse e-mail avant de lancer une vérification.');
        abort_unless($erasureRequest->canBeVerified(), 409, 'Seul un effacement accepté peut être vérifié.');
        $refusal = $erasureRequest->verificationRefusal();
        abort_if($refusal !== null, 409, (string) $refusal);

        $key = 'verify-erasure:'.$erasureRequest->id;
        abort_if(RateLimiter::tooManyAttempts($key, 1), 429, 'Une vérification a déjà été lancée récemment. Réessayez plus tard.');
        RateLimiter::hit($key, (int) config('scanner.verification.manual_cooldown_seconds'));

        VerifyErasureJob::dispatch($erasureRequest, manual: true);

        return $this->detail($erasureRequest)->response()->setStatusCode(202);
    }

    /**
     * Vérifications communes à tout envoi automatique (Gmail de l'utilisateur ou SMTP de l'instance).
     */
    private function ensureCanSendByEmail(User $user, ErasureRequest $erasureRequest): void
    {
        abort_unless($user->hasVerifiedEmail(), 403, 'Vérifiez votre adresse e-mail avant d\'envoyer une demande.');
        // Par le SMTP de l'instance, la lettre part de l'adresse de la structure : pas de compte Gmail à relier.
        abort_if(config('services.mail_sender') !== 'smtp' && $user->googleAccount === null, 422, 'Connectez votre compte Gmail dans les paramètres avant d\'envoyer.');
        abort_if($erasureRequest->organization->privacy_email === null, 422, 'Cet organisme n\'a pas d\'adresse e-mail de contact.');
        // Dernier contrôle avant l'envoi : le brouillon a pu être créé avant que la règle n'existe.
        $refusal = $erasureRequest->organization->gmailRefusalFor($user);
        abort_if($refusal !== null, 422, (string) $refusal);

        // Quotas quotidiens (demandes + relances), réglés par instance : par agent, et pour toute l'instance
        // (réputation de l'adresse d'envoi partagée ; 0 = pas de plafond global).
        $limit = (int) config('services.daily_send_limit');
        abort_if(RateLimiter::tooManyAttempts('mail-send:'.$user->id, $limit), 429, "Limite de {$limit} envois par jour atteinte. Réessayez demain.");
        $instanceLimit = (int) config('services.daily_send_limit_instance');
        abort_if(
            $instanceLimit > 0 && RateLimiter::tooManyAttempts('mail-send:instance', $instanceLimit),
            429,
            "Limite de {$instanceLimit} envois par jour atteinte pour la structure. Réessayez demain.",
        );
        RateLimiter::hit('mail-send:'.$user->id, 60 * 60 * 24);
        if ($instanceLimit > 0) {
            RateLimiter::hit('mail-send:instance', 60 * 60 * 24);
        }
    }

    /** Mode structure : aucun envoi (lettre, relance, envoi manuel) sans mandat en vigueur. */
    private function ensureMandate(ErasureRequest $erasureRequest): void
    {
        $refusal = $erasureRequest->mandateRefusal();
        abort_if($refusal !== null, 409, (string) $refusal);
    }

    private function detail(ErasureRequest $erasureRequest): ErasureRequestResource
    {
        return new ErasureRequestResource($erasureRequest->refresh()->load(ErasureRequest::DETAIL_RELATIONS));
    }

    /**
     * Le worker n'envoie rien au nom d'un compte désactivé (SendErasureRequestJob::stillRelevant) : un admin qui
     * reprend la demande d'un agent désactivé ou anonymisé reçoit donc un refus clair, pas un 202 sans effet.
     */
    private function ensureOwnerActive(ErasureRequest $erasureRequest): void
    {
        abort_unless(
            $erasureRequest->user->isActive(),
            409,
            'Le compte de l\'agent qui suit cette demande est désactivé : aucun e-mail ne part en son nom. Envoyez la lettre vous-même, puis enregistrez l\'envoi.',
        );
    }
}
