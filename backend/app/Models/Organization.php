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
 * @property Carbon|null $verified_at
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

    /**
     * L'application peut-elle écrire SEULE (envoi Gmail) à l'adresse de cet organisme pour cet utilisateur ?
     *
     * Une adresse saisie par un autre utilisateur et jamais vérifiée n'est pas fiable : n'importe qui
     * pourrait ajouter un site avec sa propre adresse pour recevoir les lettres (nom, adresse, téléphone)
     * des autres. Dans ce cas l'envoi reste manuel : l'utilisateur contrôle l'adresse lui-même.
     */
    public function acceptsGmailFrom(User $user): bool
    {
        return $this->privacy_email !== null && $this->contactsTrustedBy($user);
    }

    /**
     * Les coordonnées (e-mail, formulaire, DPO) peuvent-elles être montrées à cet utilisateur ?
     * Non si un autre utilisateur les a saisies et que personne ne les a vérifiées : ce serait laisser
     * n'importe qui détourner vers sa propre adresse les demandes (et les pièces) des autres.
     */
    public function contactsTrustedBy(?User $user): bool
    {
        return ! $this->user_created || $this->isVerified() || ($user !== null && $this->created_by === $user->id);
    }

    /**
     * Pourquoi l'envoi Gmail est refusé pour cet utilisateur (null : il est possible).
     * Une seule règle pour la création et la modification d'une demande.
     */
    public function gmailRefusalFor(User $user): ?string
    {
        return match (true) {
            $this->privacy_email === null => self::NO_CONTACT_MESSAGE,
            ! $this->acceptsGmailFrom($user) => self::UNTRUSTED_CONTACT_MESSAGE,
            default => null,
        };
    }
}
