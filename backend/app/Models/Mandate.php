<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Mandat signé par l'usager : autorise l'agent à agir en son nom jusqu'à expires_on.
 * Le PDF est chiffré avant d'être écrit sur le disque (Crypt, APP_KEY) : une copie du dossier
 * storage/ ne suffit pas à le lire.
 *
 * @property int $id
 * @property int $beneficiary_id
 * @property string $path
 * @property string $original_name
 * @property CarbonImmutable $signed_on
 * @property CarbonImmutable $expires_on
 * @property CarbonImmutable|null $revoked_at
 * @property-read Beneficiary $beneficiary
 */
#[Fillable(['signed_on', 'expires_on'])]
class Mandate extends Model
{
    use Prunable;

    public const DISK = 'local';

    protected function casts(): array
    {
        return [
            'original_name' => 'encrypted',
            'signed_on' => 'immutable_date',
            'expires_on' => 'immutable_date',
            'revoked_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        // Le fichier part avec la ligne (la cascade SQL, elle, ne passe pas ici : voir Beneficiary::purge).
        static::deleted(fn (Mandate $mandate) => Storage::disk(self::DISK)->delete($mandate->path));
    }

    /** Enregistre le PDF chiffré et crée le mandat. */
    public static function store(Beneficiary $beneficiary, UploadedFile $file, string $signedOn, string $expiresOn): self
    {
        $path = 'mandates/'.Str::uuid()->toString().'.bin';
        Storage::disk(self::DISK)->put($path, Crypt::encryptString(base64_encode((string) $file->get())));

        $mandate = new self(['signed_on' => $signedOn, 'expires_on' => $expiresOn]);
        $mandate->path = $path;
        $mandate->original_name = $file->getClientOriginalName();
        $beneficiary->mandates()->save($mandate);

        return $mandate;
    }

    /** Contenu du PDF, déchiffré. */
    public function contents(): string
    {
        return base64_decode(Crypt::decryptString((string) Storage::disk(self::DISK)->get($this->path)), true) ?: '';
    }

    /** @return BelongsTo<Beneficiary, $this> */
    public function beneficiary(): BelongsTo
    {
        return $this->belongsTo(Beneficiary::class);
    }

    /**
     * Mandats en vigueur aujourd'hui.
     *
     * @param  Builder<Mandate>  $query
     */
    public function scopeValid(Builder $query): void
    {
        $today = now()->toDateString();
        $query->whereNull('revoked_at')->whereDate('signed_on', '<=', $today)->whereDate('expires_on', '>=', $today);
    }

    public function isValid(): bool
    {
        $today = CarbonImmutable::today();

        return $this->revoked_at === null && $this->signed_on->lte($today) && $this->expires_on->gte($today);
    }

    /**
     * Mandats expirés ou révoqués depuis retention.mandates_months : supprimés par model:prune, fichier compris
     * (événement deleted).
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        $cutoff = now()->subMonths((int) config('retention.mandates_months'));

        return static::query()->where(fn (Builder $q) => $q
            ->whereDate('expires_on', '<', $cutoff->toDateString())
            ->orWhere('revoked_at', '<', $cutoff));
    }

    /** @return 'valid'|'expired'|'revoked'|'pending' */
    public function state(): string
    {
        return match (true) {
            $this->revoked_at !== null => 'revoked',
            $this->expires_on->lt(CarbonImmutable::today()) => 'expired',
            $this->signed_on->gt(CarbonImmutable::today()) => 'pending',
            default => 'valid',
        };
    }
}
