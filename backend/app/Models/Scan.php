<?php

namespace App\Models;

use App\Enums\ScanStatus;
use App\Enums\ScanTrigger;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Une recherche des données publiques de l'utilisateur.
 *
 * @property int $id
 * @property int $user_id
 * @property ScanTrigger $trigger
 * @property ScanStatus $status
 * @property array<string, array{status: string, found?: int, error?: string}>|null $report
 * @property int $new_findings_count
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property Carbon $created_at
 * @property int|null $beneficiary_id
 * @property-read User $user
 * @property-read Beneficiary|null $beneficiary
 */
#[Fillable(['beneficiary_id', 'trigger', 'status', 'report', 'new_findings_count', 'started_at', 'finished_at'])]
class Scan extends Model
{
    use Prunable;

    protected $attributes = [
        'status' => 'queued',
        'new_findings_count' => 0,
    ];

    protected function casts(): array
    {
        return [
            'trigger' => ScanTrigger::class,
            'status' => ScanStatus::class,
            'report' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Usager recherché (mode structure) ; null = l'agent lui-même.
     *
     * @return BelongsTo<Beneficiary, $this>
     */
    public function beneficiary(): BelongsTo
    {
        return $this->belongsTo(Beneficiary::class);
    }

    /** @return HasMany<Finding, $this> */
    public function findings(): HasMany
    {
        return $this->hasMany(Finding::class);
    }

    /**
     * @param  Builder<Scan>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereIn('status', ScanStatus::active());
    }

    /**
     * Scans restés « en file » ou « en cours » bien au-delà de la durée maximale d'un scan (worker arrêté,
     * job perdu) : marqués en échec. Sans cela, un tel scan bloquait pour toujours les nouveaux scans (409),
     * le scan mensuel automatique, et la page relisait la liste toutes les 3 s sans fin.
     * Si le worker reprend le job plus tard, Scanner::run() l'ignore (le scan n'est plus actif).
     *
     * @return int nombre de scans marqués en échec
     */
    public static function failAbandoned(?User $user = null): int
    {
        return static::query()
            ->active()
            ->when($user !== null, fn (Builder $q) => $q->where('user_id', $user?->id))
            ->where('created_at', '<', now()->subMinutes((int) config('scanner.scan.abandoned_after_minutes')))
            ->update(['status' => ScanStatus::Failed->value, 'finished_at' => now()]);
    }

    /**
     * Les scans ne servent qu'à l'historique : purgés après 12 mois (les résultats restent).
     *
     * @return Builder<Scan>
     */
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subMonths((int) config('scanner.scan.scans_retention_months')));
    }
}
