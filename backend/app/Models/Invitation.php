<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Invitation d'un agent ou d'un admin (mode structure). Lien à usage unique, qui expire.
 *
 * @property int $id
 * @property string $email
 * @property UserRole $role
 * @property string $token_hash
 * @property int|null $invited_by
 * @property Carbon $expires_at
 * @property Carbon|null $accepted_at
 * @property-read User|null $inviter
 */
class Invitation extends Model
{
    protected function casts(): array
    {
        return [
            'email' => 'encrypted',
            'role' => UserRole::class,
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    /**
     * Crée l'invitation et rend le jeton en clair : il ne sera plus jamais lisible ensuite.
     *
     * @return array{0: self, 1: string}
     */
    public static function issue(string $email, UserRole $role, User $inviter): array
    {
        $token = Str::random(64);
        $invitation = new self;
        $invitation->forceFill([
            'email' => $email,
            'role' => $role,
            'token_hash' => hash('sha256', $token),
            'invited_by' => $inviter->id,
            'expires_at' => now()->addDays((int) config('team.invitation_days')),
        ])->save();

        return [$invitation, $token];
    }

    /** Invitation pas encore acceptée pour ce jeton (expirée ou non). */
    public static function pendingFor(string $token): ?self
    {
        return self::where('token_hash', hash('sha256', $token))->whereNull('accepted_at')->first();
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    /** Supprime les invitations envoyées à cette adresse (chiffrée en base : comparaison après déchiffrement). */
    public static function deleteForEmail(string $email): void
    {
        $email = mb_strtolower($email);
        self::query()->lazyById()
            ->filter(fn (self $invitation) => mb_strtolower($invitation->email) === $email)
            ->each(fn (self $invitation) => $invitation->delete());
    }
}
