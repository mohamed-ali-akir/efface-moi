<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Chiffre les données personnelles déjà en base qui étaient encore en clair : nom du compte,
 * objet et texte des lettres, détails de l'historique (dont la note de réponse saisie par l'utilisateur).
 * Les modèles les lisent ensuite avec le cast "encrypted" (même format : Crypt::encryptString, clé APP_KEY).
 *
 * - Réversible : down() remet tout en clair.
 * - Rejouable : une valeur déjà chiffrée (up) ou déjà en clair (down) est laissée telle quelle,
 *   donc une migration interrompue peut être relancée sans rien abîmer.
 * - Ne touche pas à updated_at (la purge à 12 mois s'appuie dessus) : DB::table n'écrit que la colonne.
 *
 * À faire AVANT de migrer en production : sauvegarder la base et APP_KEY. Sans la clé, ces colonnes
 * deviennent illisibles, comme le profil et le jeton Google qui étaient déjà chiffrés.
 */
return new class extends Migration
{
    /** Table => colonnes à chiffrer. */
    private const COLUMNS = [
        'users' => ['name'],
        'erasure_requests' => ['subject', 'body'],
        'request_events' => ['payload'],
    ];

    public function up(): void
    {
        $this->rewrite(fn (string $value) => $this->isEncrypted($value) ? null : Crypt::encryptString($value));
    }

    public function down(): void
    {
        $this->rewrite(function (string $value) {
            try {
                return Crypt::decryptString($value);
            } catch (DecryptException) {
                return null; // déjà en clair
            }
        });
    }

    /**
     * Applique $transform à chaque valeur non nulle ; null = ne rien changer.
     *
     * @param  Closure(string): (string|null)  $transform
     */
    private function rewrite(Closure $transform): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            // chunkById : par paquets de 200 lignes, pour ne pas charger toute la table en mémoire.
            DB::table($table)->select(['id', ...$columns])->chunkById(200, function ($rows) use ($table, $columns, $transform) {
                foreach ($rows as $row) {
                    $changes = [];
                    foreach ($columns as $column) {
                        $value = $row->{$column};
                        $new = $value === null ? null : $transform((string) $value);
                        if ($new !== null) {
                            $changes[$column] = $new;
                        }
                    }
                    if ($changes !== []) {
                        DB::table($table)->where('id', $row->id)->update($changes);
                    }
                }
            });
        }
    }

    private function isEncrypted(string $value): bool
    {
        try {
            Crypt::decryptString($value);

            return true;
        } catch (DecryptException) {
            return false;
        }
    }
};
