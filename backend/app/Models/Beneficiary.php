<?php

namespace App\Models;

use App\Enums\RequestStatus;
use Database\Factories\BeneficiaryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Dossier d'un usager (mode structure) : la personne au nom de laquelle l'agent agit,
 * distincte du profil de l'agent. Identité et coordonnées chiffrées avec APP_KEY.
 *
 * @property int $id
 * @property int $user_id
 * @property string $first_name
 * @property string $last_name
 * @property string|null $email
 * @property string|null $postal_address
 * @property string|null $phone
 * @property-read User $user
 */
#[Fillable(['first_name', 'last_name', 'email', 'postal_address', 'phone'])]
class Beneficiary extends Model
{
    /** @use HasFactory<BeneficiaryFactory> */
    use HasFactory, Prunable;

    protected function casts(): array
    {
        return [
            'first_name' => 'encrypted',
            'last_name' => 'encrypted',
            'email' => 'encrypted',
            'postal_address' => 'encrypted',
            'phone' => 'encrypted',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Mandate, $this> */
    public function mandates(): HasMany
    {
        return $this->hasMany(Mandate::class);
    }

    /** @return HasMany<ErasureRequest, $this> */
    public function erasureRequests(): HasMany
    {
        return $this->hasMany(ErasureRequest::class);
    }

    /** @return HasMany<Scan, $this> */
    public function scans(): HasMany
    {
        return $this->hasMany(Scan::class);
    }

    /** Mandat en vigueur aujourd'hui (signé, non échu, non révoqué), le plus récent. */
    public function validMandate(): ?Mandate
    {
        return $this->mandates()->valid()->latest('signed_on')->latest('id')->first();
    }

    public function hasValidMandate(): bool
    {
        return $this->validMandate() !== null;
    }

    /**
     * Effacement complet du dossier : demandes (et leur historique), recherches et leurs résultats,
     * mandats et leurs fichiers, puis l'usager. Les mandats passent par Eloquent pour supprimer
     * les fichiers chiffrés, que la cascade SQL ne voit pas.
     */
    public function purge(): void
    {
        DB::transaction(function () {
            $this->mandates()->get()->each->delete();
            Finding::where('beneficiary_id', $this->id)->orWhereIn('scan_id', $this->scans()->select('id'))->delete();
            Finding::whereIn('erasure_request_id', $this->erasureRequests()->select('id'))->delete();
            $this->scans()->delete();
            $this->erasureRequests()->delete();
            $this->delete();
        });
    }

    /**
     * Dossiers à supprimer (model:prune) : aucune demande en cours, aucun mandat valide, et rien de modifié
     * dans le dossier ou ses mandats, ni demande clôturée, ni brouillon modifié, depuis retention.beneficiaries_months.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        $cutoff = now()->subMonths((int) config('retention.beneficiaries_months'));
        $mandateCutoff = now()->subMonths((int) config('retention.mandates_months'));

        return static::query()
            ->where('updated_at', '<', $cutoff)
            // Garde le dossier : une demande en cours (envoyée, pas encore clôturée), une demande clôturée depuis moins
            // que la durée (même point de départ que ErasureRequest::prunable), ou un brouillon modifié depuis moins que la
            // durée. Un brouillon jamais envoyé ne garde pas le dossier indéfiniment. Les demandes partent avec le
            // dossier (clé étrangère en cascade).
            ->whereDoesntHave('erasureRequests', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->whereNotIn('status', [RequestStatus::Closed, RequestStatus::Draft])
                ->orWhere(fn (Builder $q) => $q->where('status', RequestStatus::Closed)->where('closed_at', '>=', $cutoff))
                ->orWhere(fn (Builder $q) => $q->where('status', RequestStatus::Draft)->where('updated_at', '>=', $cutoff)),
            ))
            // Un mandat encore dans sa durée de conservation (Mandate::prunable) garde le dossier.
            ->whereDoesntHave('mandates', fn (Builder $q) => $q->where(
                fn (Builder $q) => $q
                    ->where(fn (Builder $q) => $q
                        ->whereDate('expires_on', '>=', $mandateCutoff->toDateString())
                        ->where(fn (Builder $q) => $q->whereNull('revoked_at')->orWhere('revoked_at', '>=', $mandateCutoff)))
                    ->orWhere('updated_at', '>=', $cutoff),
            ));
    }

    /** Suppression par model:prune : même chemin que la suppression demandée par l'agent (fichiers compris). */
    public function prune(): ?bool
    {
        $this->purge();

        return true;
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }
}
