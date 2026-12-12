<?php

namespace App\Models;

use App\Enums\Channel;
use App\Enums\DataType;
use App\Enums\EventType;
use App\Enums\LegalGround;
use App\Enums\ProcessingBasis;
use App\Enums\RequestKind;
use App\Enums\RequestStatus;
use App\Enums\SendMethod;
use App\Enums\VerificationStatus;
use App\Exceptions\InvalidTransitionException;
use App\Services\Web\UrlNormalizer;
use Database\Factories\ErasureRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Une demande d'effacement (art. 17) / d'opposition (art. 21).
 *
 * "status", "sent_at", "send_method", "received_at" et "due_at" ne sont volontairement PAS dans Fillable :
 * ils ne changent que via transitionTo().
 *
 * @property int $id
 * @property int $user_id
 * @property int $organization_id
 * @property RequestKind $kind
 * @property string|null $details
 * @property string $url
 * @property string|null $url_hash
 * @property Collection<int, DataType> $data_types
 * @property Collection<int, LegalGround> $legal_grounds
 * @property Channel $channel
 * @property RequestStatus $status
 * @property string $subject
 * @property string $body
 * @property Carbon|null $sent_at
 * @property SendMethod|null $send_method
 * @property Carbon|null $received_at
 * @property Carbon|null $due_at
 * @property ProcessingBasis $processing_basis
 * @property bool $marketing
 * @property bool $identity_block
 * @property Carbon|null $sending_started_at
 * @property VerificationStatus|null $verification
 * @property Carbon|null $next_check_at
 * @property int $check_count
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property int|null $beneficiary_id
 * @property-read User $user
 * @property-read Beneficiary|null $beneficiary
 * @property-read Organization $organization
 * @property-read \Illuminate\Database\Eloquent\Collection<int, RequestEvent> $events
 */
#[Fillable(['beneficiary_id', 'organization_id', 'kind', 'url', 'data_types', 'legal_grounds', 'processing_basis', 'marketing', 'identity_block', 'details', 'channel', 'subject', 'body'])]
class ErasureRequest extends Model
{
    /** @use HasFactory<ErasureRequestFactory> */
    use HasFactory, Prunable;

    /** Relations chargées pour la page de détail (une seule liste, utilisée partout). */
    public const DETAIL_RELATIONS = ['organization', 'events', 'checks'];

    /** Vrai uniquement pendant l'exécution de transitionTo(). */
    private bool $transitioning = false;

    protected $attributes = [
        'status' => 'draft',
        'kind' => 'erasure',
        'processing_basis' => 'unknown',
        'marketing' => false,
        'identity_block' => false,
    ];

    protected function casts(): array
    {
        return [
            // Colonne JSON <-> collection d'enums : ["name","email"] <-> Collection<DataType>
            'data_types' => AsEnumCollection::of(DataType::class),
            'legal_grounds' => AsEnumCollection::of(LegalGround::class),
            'kind' => RequestKind::class,
            // L'adresse de la page dit souvent qui est la personne (profil, annonce) : chiffrée, empreinte
            // url_hash (sha256 de l'URL normalisée) gardée en clair pour retrouver les doublons.
            'url' => 'encrypted',
            'details' => 'encrypted',
            // La lettre contient le nom, l'adresse et le téléphone de l'utilisateur : chiffrée en base.
            'subject' => 'encrypted',
            'body' => 'encrypted',
            'channel' => Channel::class,
            'status' => RequestStatus::class,
            'sent_at' => 'datetime',
            'send_method' => SendMethod::class,
            'received_at' => 'datetime',
            'due_at' => 'datetime',
            'closed_at' => 'datetime',
            'processing_basis' => ProcessingBasis::class,
            'marketing' => 'boolean',
            'identity_block' => 'boolean',
            'sending_started_at' => 'datetime',
            'verification' => VerificationStatus::class,
            'next_check_at' => 'datetime',
            'check_count' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (ErasureRequest $request) {
            if ($request->isDirty('url') || $request->url_hash === null) {
                $request->url_hash = app(UrlNormalizer::class)->hash((string) $request->url);
            }
        });

        // Garde-fou : toute modification du statut hors de transitionTo() est un bug.
        static::updating(function (ErasureRequest $request) {
            if ($request->isDirty('status') && ! $request->transitioning) {
                throw new LogicException('Le statut ne peut changer que via transitionTo().');
            }
        });
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Usager au nom duquel l'agent agit (mode structure) ; null = l'agent pour lui-même.
     *
     * @return BelongsTo<Beneficiary, $this>
     */
    public function beneficiary(): BelongsTo
    {
        return $this->belongsTo(Beneficiary::class);
    }

    /**
     * Raison de refuser tout envoi (lettre ou relance), ou null si l'envoi est permis.
     * En mode structure, l'agent n'envoie rien sans un mandat en vigueur de l'usager.
     */
    public function mandateRefusal(): ?string
    {
        if (config('app.mode') !== 'structure') {
            return null;
        }
        if ($this->beneficiary === null) {
            return 'En mode structure, une demande s\'envoie au nom d\'un usager.';
        }

        return $this->beneficiary->hasValidMandate()
            ? null
            : 'Aucun mandat en vigueur pour cet usager (absent, expiré ou révoqué) : envoi refusé.';
    }

    /**
     * Raison de refuser une vérification d'effacement (lecture de la page par le serveur), ou null si elle est
     * permise : l'agent doit être actif et, en mode structure, l'usager sous mandat en vigueur. Une recherche au
     * nom d'un usager sans mandat traite ses données sans base légale, même pour constater un effacement.
     */
    public function verificationRefusal(): ?string
    {
        if (! $this->user->isActive()) {
            return 'Le compte de l\'agent qui suit cette demande est désactivé : vérification suspendue.';
        }

        return $this->mandateRefusal() === null
            ? null
            : 'Aucun mandat en vigueur pour cet usager (absent, expiré ou révoqué) : vérification refusée.';
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return HasMany<RequestEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(RequestEvent::class)->orderBy('occurred_at')->orderBy('id');
    }

    /**
     * Seul point d'entrée pour changer de statut : vérifie la transition,
     * applique les attributs liés (sent_at, due_at…) et enregistre l'événement,
     * le tout dans une transaction.
     *
     * @param  array<string, mixed>  $attributes  colonnes à modifier en même temps (ex. sent_at, due_at)
     * @param  array<string, mixed>  $payload  détails stockés dans l'historique
     */
    public function transitionTo(RequestStatus $to, array $attributes = [], array $payload = []): void
    {
        if (! $this->status->canTransitionTo($to)) {
            throw InvalidTransitionException::between($this->status, $to);
        }

        // Effacement accepté : on programme la vérification que la page ne contient plus les données.
        if ($to === RequestStatus::Accepted && $this->kind === RequestKind::Erasure) {
            $attributes += [
                'verification' => VerificationStatus::Pending,
                'next_check_at' => now()->addDays((int) config('scanner.verification.first_delay_days')),
                'check_count' => 0,
            ];
        }

        // Clôture : la durée de conservation part de cette date (config retention.requests_months).
        if ($to === RequestStatus::Closed) {
            $attributes += ['closed_at' => now()];
        }

        DB::transaction(function () use ($to, $attributes, $payload) {
            $this->transitioning = true;

            try {
                $this->forceFill([...$attributes, 'status' => $to])->save();
            } finally {
                $this->transitioning = false;
            }

            $this->recordEvent(EventType::forStatus($to), $payload);
        });
    }

    /**
     * Ajoute une ligne à l'historique sans changer le statut (création, relance, échec d'envoi…).
     *
     * @param  array<string, mixed>  $payload
     */
    public function recordEvent(EventType $type, array $payload = []): RequestEvent
    {
        return $this->events()->create([
            'type' => $type,
            'payload' => $payload === [] ? null : $payload,
        ]);
    }

    public function isDraft(): bool
    {
        return $this->status === RequestStatus::Draft;
    }

    public function hasComplaint(): bool
    {
        if ($this->status === RequestStatus::Complaint) {
            return true;
        }

        // Historique déjà chargé : on évite une requête SQL supplémentaire.
        return $this->relationLoaded('events')
            ? $this->events->contains('type', EventType::ComplaintGenerated)
            : $this->events()->where('type', EventType::ComplaintGenerated)->exists();
    }

    /**
     * Plainte CNIL : refus ou délai dépassé ; après une acceptation, seulement si la vérification
     * montre que les données sont toujours en ligne.
     */
    public function canFileComplaint(): bool
    {
        if (! $this->status->canTransitionTo(RequestStatus::Complaint)) {
            return false;
        }

        return $this->status !== RequestStatus::Accepted || $this->verification === VerificationStatus::StillPresent;
    }

    /**
     * Vérification manuelle possible tant qu'un effacement a été accepté (y compris pour revérifier).
     */
    public function canBeVerified(): bool
    {
        return $this->kind === RequestKind::Erasure
            && $this->verification !== null
            && in_array($this->status, [RequestStatus::Accepted, RequestStatus::Complaint], true);
    }

    /** @return HasMany<ErasureCheck, $this> */
    public function checks(): HasMany
    {
        return $this->hasMany(ErasureCheck::class)->orderByDesc('checked_at')->orderByDesc('id');
    }

    /**
     * Demandes dont une vérification automatique est due (tâche quotidienne). Une demande clôturée par
     * l'utilisateur n'est plus relue : mêmes statuts que pour une vérification manuelle (canBeVerified).
     *
     * @param  Builder<ErasureRequest>  $query
     */
    public function scopeDueForVerification(Builder $query): void
    {
        $query->where('verification', VerificationStatus::Pending)
            ->whereIn('status', [RequestStatus::Accepted, RequestStatus::Complaint])
            ->where('next_check_at', '<=', now());
    }

    /**
     * Actions proposées à l'utilisateur selon le statut. Le front se contente
     * d'afficher les boutons correspondants : la règle métier reste ici.
     *
     * @return list<string>
     */
    public function availableActions(): array
    {
        $status = $this->status;
        $actions = [];

        if ($status === RequestStatus::Draft) {
            $actions[] = 'edit';
            $actions[] = $this->channel === Channel::Gmail ? 'send' : 'mark_sent';
        }
        if ($this->awaitsReceptionDate()) {
            $actions[] = 'record_reception';
        }
        if ($status === RequestStatus::Overdue) {
            $actions[] = 'reminder';
        }
        if ($this->responseOutcomes() !== []) {
            $actions[] = 'respond';
        }
        if ($this->canFileComplaint()) {
            $actions[] = 'complaint';
        }
        if ($this->canBeVerified()) {
            $actions[] = 'verify';
        }
        if ($status->canTransitionTo(RequestStatus::Closed)) {
            $actions[] = 'close';
        }
        if ($this->hasComplaint()) {
            $actions[] = 'download_complaint';
        }
        $actions[] = 'delete';

        return $actions;
    }

    /**
     * Courrier envoyé dont l'accusé de réception n'est pas encore saisi : le délai ne court pas encore.
     */
    public function awaitsReceptionDate(): bool
    {
        return in_array($this->status, RequestStatus::awaitingResponse(), true) && $this->received_at === null;
    }

    /**
     * Courriers partis depuis plus de $days jours sans date de réception (rappel à l'utilisateur).
     *
     * @param  Builder<ErasureRequest>  $query
     */
    public function scopeMissingReceptionDate(Builder $query, int $days): void
    {
        $query->whereIn('status', RequestStatus::awaitingResponse())->whereNull('received_at')->where('sent_at', '<', now()->subDays($days));
    }

    /**
     * Réponses de l'organisme que l'on peut saisir dans le statut actuel.
     *
     * @return list<string>
     */
    public function responseOutcomes(): array
    {
        // Une réponse n'a de sens qu'une fois la demande envoyée.
        if (! in_array($this->status, [RequestStatus::Sent, RequestStatus::Extended, RequestStatus::Overdue], true)) {
            return [];
        }

        $outcomes = [];
        foreach (['accepted' => RequestStatus::Accepted, 'refused' => RequestStatus::Refused, 'extended' => RequestStatus::Extended] as $outcome => $status) {
            if ($this->status->canTransitionTo($status)) {
                $outcomes[] = $outcome;
            }
        }

        return $outcomes;
    }

    /**
     * Demandes dont le délai légal est dépassé (utilisé par CheckDeadlinesCommand).
     *
     * @param  Builder<ErasureRequest>  $query
     */
    public function scopePastDue(Builder $query): void
    {
        $query->whereIn('status', RequestStatus::awaitingResponse())->where('due_at', '<', now());
    }

    /**
     * Conservation limitée : les demandes clôturées depuis plus de 12 mois sont supprimées
     * par "php artisan model:prune" (planifiée chaque jour dans routes/console.php).
     *
     * @return Builder<ErasureRequest>
     */
    public function prunable(): Builder
    {
        return static::where('status', RequestStatus::Closed)
            ->where('closed_at', '<', now()->subMonths((int) config('retention.requests_months')));
    }
}
