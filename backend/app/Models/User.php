<?php

namespace App\Models;

use App\Enums\UserRole;
use App\Notifications\ResetPassword;
use App\Notifications\VerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

// MustVerifyEmail : Laravel envoie le lien de vérification à l'inscription (événement Registered).
// Tant que l'e-mail n'est pas vérifié, l'envoi via Gmail et le scanner sont refusés : ce contrôle est fait
// dans ErasureRequestActionController et ScanController (hasVerifiedEmail), pas par le middleware "verified",
// car la relance en canal manuel reste possible sans e-mail vérifié.
/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $remember_token
 * @property UserRole $role
 * @property Carbon|null $deactivated_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Profile|null $profile
 * @property-read GoogleAccount|null $googleAccount
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $attributes = [
        'role' => 'agent',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            // Le nom est une donnée personnelle : chiffré en base, comme le profil.
            // (L'adresse e-mail reste en clair : la connexion la recherche dans la table.)
            'name' => 'encrypted',
            // Ni rôle ni désactivation dans Fillable : ils ne changent que par l'administration de l'équipe.
            'role' => UserRole::class,
            'deactivated_at' => 'datetime',
            'last_login_at' => 'datetime',
            'inactivity_notified_at' => 'datetime',
            'anonymized_at' => 'datetime',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function isActive(): bool
    {
        return $this->deactivated_at === null;
    }

    /**
     * Admins qui peuvent réellement administrer : actifs ET adresse vérifiée (les routes /api/admin exigent
     * « verified »). Un admin non vérifié ne compte donc pas pour la règle « au moins un admin actif ».
     *
     * @param  Builder<User>  $query
     */
    public function scopeOperationalAdmins(Builder $query): void
    {
        $query->where('role', UserRole::Admin)->whereNull('deactivated_at')->whereNotNull('email_verified_at');
    }

    /** @return HasOne<Profile, $this> */
    public function profile(): HasOne
    {
        return $this->hasOne(Profile::class);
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

    /** @return HasMany<Beneficiary, $this> */
    public function beneficiaries(): HasMany
    {
        return $this->hasMany(Beneficiary::class);
    }

    /** @return HasMany<Finding, $this> */
    public function findings(): HasMany
    {
        return $this->hasMany(Finding::class);
    }

    /** @return HasOne<GoogleAccount, $this> */
    public function googleAccount(): HasOne
    {
        return $this->hasOne(GoogleAccount::class);
    }

    /**
     * Remplace la notification par défaut pour que le lien pointe vers notre route d'API.
     */
    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyEmail);
    }

    /**
     * Même principe pour le mot de passe oublié : e-mail en français, lien vers la page React.
     */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new ResetPassword($token));
    }
}
