<?php

namespace App\Services;

use App\Models\SecurityEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Écrit le journal de sécurité. Règle : aucune donnée personnelle en clair. L'acteur et l'objet sont
 * des identifiants ; une adresse e-mail (connexion échouée) ou une IP devient une empreinte HMAC
 * (clé APP_KEY), qui permet de rapprocher deux lignes sans révéler la valeur.
 */
class SecurityLog
{
    public const LOGIN = 'login';

    public const LOGIN_FAILED = 'login_failed';

    public const THROTTLED = 'throttled';

    public const FORBIDDEN = 'forbidden';

    public const INVITATION_SENT = 'invitation_sent';

    public const ROLE_CHANGED = 'role_changed';

    public const USER_DEACTIVATED = 'user_deactivated';

    public const USER_REACTIVATED = 'user_reactivated';

    /** Compte anonymisé par agents:review-inactive. */
    public const USER_ANONYMIZED = 'user_anonymized';

    public const MANDATE_UPLOADED = 'mandate_uploaded';

    public const MANDATE_VIEWED = 'mandate_viewed';

    public const MANDATE_REVOKED = 'mandate_revoked';

    public const CONTACT_VERIFIED = 'contact_verified';

    public const CONTACT_REJECTED = 'contact_rejected';

    public const EXPORTED = 'exported';

    public const DELETED = 'deleted';

    /**
     * @param  array<string, scalar|null>  $context  jamais d'e-mail, de nom ni de texte libre saisi par l'utilisateur
     */
    public function record(string $type, ?User $actor = null, ?Model $subject = null, array $context = []): void
    {
        $ip = request()->ip();

        SecurityEvent::create([
            'type' => $type,
            'user_id' => $actor?->id,
            'subject_type' => $subject !== null ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'ip_hash' => $ip !== null ? self::fingerprint($ip) : null,
            'context' => $context === [] ? null : $context,
            'created_at' => now(),
        ]);
    }

    /** Empreinte courte et stable d'une valeur personnelle (e-mail, IP). */
    public static function fingerprint(string $value): string
    {
        return substr(hash_hmac('sha256', strtolower(trim($value)), (string) config('app.key')), 0, 16);
    }
}
