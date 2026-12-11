<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Support\Carbon;

/**
 * Une ligne du journal de sécurité (voir App\Services\SecurityLog).
 *
 * @property int $id
 * @property string $type
 * @property int|null $user_id
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property string|null $ip_hash
 * @property array<string, mixed>|null $context
 * @property Carbon $created_at
 */
class SecurityEvent extends Model
{
    use Prunable;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['context' => 'array', 'created_at' => 'datetime'];
    }

    /**
     * Purge (commande model:prune, planifiée chaque jour) : au-delà de la durée de conservation.
     *
     * @return Builder<SecurityEvent>
     */
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays((int) config('security.log_retention_days')));
    }
}
