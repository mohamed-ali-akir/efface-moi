<?php

namespace App\Models;

use App\Enums\OrganizationCategory;
use Database\Factories\OrganizationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Le « responsable de traitement » : l'organisme qui gère le site.
 *
 * @property int $id
 * @property string $name
 * @property string $domain
 * @property OrganizationCategory $category
 * @property string|null $privacy_email
 * @property string|null $privacy_form_url
 * @property string|null $dpo_name
 * @property string|null $contact_source_url
 * @property Carbon|null $verified_at
 * @property int|null $verified_by
 * @property bool $user_created
 * @property int|null $created_by
 */
#[Fillable(['name', 'domain', 'category', 'privacy_email', 'privacy_form_url', 'dpo_name'])]
class Organization extends Model
{
    /** @use HasFactory<OrganizationFactory> */
    use HasFactory;

    /** Message affiché quand l'envoi Gmail est refusé (voir acceptsGmailFrom). */
    public const UNTRUSTED_CONTACT_MESSAGE = 'L\'adresse de cet organisme a été saisie par un autre utilisateur et n\'a pas été vérifiée : contrôlez-la sur le site, puis envoyez la demande vous-même.';

    /** Message affiché quand l'envoi Gmail est demandé pour un organisme sans adresse e-mail. */
    public const NO_CONTACT_MESSAGE = 'Cet organisme n\'a pas d\'adresse e-mail de contact : envoyez la demande vous-même.';

    /** Mode structure : contact saisi par un agent, pas encore validé par un admin. */
    public const PENDING_CONTACT_MESSAGE = 'Le contact de cet organisme attend la vérification d\'un administrateur : envoyez la demande vous-même, ou attendez qu\'il soit vérifié.';

    protected function casts(): array
    {
        return [
            'category' => OrganizationCategory::class,
            'verified_at' => 'datetime',
            'user_created' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<ErasureRequest, $this> */
    public function erasureRequests(): HasMany
    {
        return $this->hasMany(ErasureRequest::class);
    }

    /**
     * Recherche par nom ou par domaine.
     *
     * @param  Builder<Organization>  $query
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        if ($term === null || trim($term) === '') {
            return;
        }

        // On échappe % et _ pour qu'ils soient cherchés littéralement dans le LIKE. Caractère d'échappement
        // « ! » déclaré par ESCAPE : SQLite n'en a aucun par défaut (le « \ » de MySQL y restait littéral),
        // et « ! » s'écrit pareil dans une chaîne SQL de MySQL, MariaDB et SQLite.
        $like = '%'.strtr(trim($term), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $query->where(fn (Builder $q) => $q->whereRaw("name like ? escape '!'", [$like])->orWhereRaw("domain like ? escape '!'", [$like]));
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null;
    }

    /** Contact vérifié il y a plus de ORGANIZATION_REVERIFY_MONTHS mois (12 par défaut) : à revérifier. */
    public function needsReverification(): bool
    {
        return $this->verified_at !== null && $this->verified_at->lt(now()->subMonths(self::reverifyAfterMonths()));
    }

    public static function reverifyAfterMonths(): int
    {
        return (int) config('team.reverify_contacts_after_months');
    }

    /**
     * L'application peut-elle écrire SEULE (envoi Gmail) à l'adresse de cet organisme pour cet utilisateur ?
     *
     * Une adresse saisie par un autre utilisateur et jamais vérifiée n'est pas fiable : n'importe qui
     * pourrait ajouter un site avec sa propre adresse pour recevoir les lettres (nom, adresse, téléphone)
     * des autres. Dans ce cas l'envoi reste manuel : l'utilisateur contrôle l'adresse lui-même.
     */
    public function acceptsGmailFrom(User $user): bool
    {
        if ($this->privacy_email === null) {
            return false;
        }

        // Mode structure : envoi automatique seulement vers un contact vérifié par un admin, car la lettre part
        // au nom d'un usager. Mode particulier : l'utilisateur peut aussi écrire à l'adresse qu'il a saisie
        // lui-même, depuis son propre Gmail.
        return $this->isVerified()
            || (config('app.mode') !== 'structure' && $this->contactsTrustedBy($user));
    }

    /**
     * Les coordonnées (e-mail, formulaire, DPO) peuvent-elles être montrées à cet utilisateur ?
     * Non si un autre utilisateur les a saisies et que personne ne les a vérifiées : ce serait laisser
     * n'importe qui détourner vers sa propre adresse les demandes (et les pièces) des autres.
     */
    public function contactsTrustedBy(?User $user): bool
    {
        // Un admin voit les coordonnées en attente : c'est lui qui doit les contrôler avant de les valider.
        return ! $this->user_created || $this->isVerified()
            || ($user !== null && ($this->created_by === $user->id || $user->isAdmin()));
    }

    /**
     * Pourquoi l'envoi Gmail est refusé pour cet utilisateur (null : il est possible).
     * Une seule règle pour la création et la modification d'une demande.
     */
    public function gmailRefusalFor(User $user): ?string
    {
        return match (true) {
            $this->privacy_email === null => self::NO_CONTACT_MESSAGE,
            ! $this->acceptsGmailFrom($user) => config('app.mode') === 'structure' ? self::PENDING_CONTACT_MESSAGE : self::UNTRUSTED_CONTACT_MESSAGE,
            default => null,
        };
    }
}
