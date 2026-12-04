<?php

namespace App\Http\Requests;

use App\Enums\ScanTrigger;
use App\Models\Scan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateProfileRequest extends FormRequest
{
    /** Après une recherche lancée à la main, l'identité recherchée est figée pendant ce nombre de jours. */
    public const IDENTITY_LOCK_DAYS = 30;

    /** Champs du profil que le scanner recherche (voir Identity::forUser). */
    private const IDENTITY_FIELDS = ['first_name', 'last_name', 'phone'];

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            // Facultatifs (minimisation des données) : utilisés seulement dans l'en-tête des lettres.
            'postal_address' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:30'],
            // Scan mensuel automatique de ses données publiques (consentement explicite, désactivé par défaut).
            'auto_scan' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Le scanner cherche le nom et le téléphone du profil. Sans limite, il suffirait de changer de nom
     * avant chaque recherche pour chercher quelqu'un d'autre. Après une recherche lancée à la main,
     * ces champs ne se modifient donc plus pendant 30 jours : une seule identité recherchée par mois.
     * L'adresse postale et l'option de scan automatique restent modifiables à tout moment.
     *
     * @return list<\Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $profile = $this->user()->profile()->first();
                if ($profile === null || $validator->errors()->isNotEmpty()) {
                    return;
                }

                $changed = array_filter(
                    self::IDENTITY_FIELDS,
                    fn (string $field) => trim((string) $this->input($field)) !== trim((string) $profile->{$field}),
                );
                if ($changed === []) {
                    return;
                }

                /** @var Scan|null $lastScan */
                $lastScan = $this->user()->scans()
                    ->where('trigger', ScanTrigger::Manual)
                    ->where('created_at', '>', now()->subDays(self::IDENTITY_LOCK_DAYS))
                    ->latest()
                    ->first();
                if ($lastScan === null) {
                    return;
                }

                $until = $lastScan->created_at->addDays(self::IDENTITY_LOCK_DAYS)
                    ->timezone(config('app.display_timezone'))->format('d/m/Y');
                foreach ($changed as $field) {
                    $validator->errors()->add($field, "Vous avez lancé une recherche de vos données il y a moins de 30 jours : le nom et le téléphone recherchés ne peuvent pas changer avant le {$until}.");
                }
            },
        ];
    }
}
