<?php

use App\Services\Web\UrlNormalizer;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Chiffre l'URL des demandes et des résultats du scanner (cast "encrypted", clé APP_KEY). Une adresse de page
 * dit souvent qui est la personne (profil, annonce, article). Une empreinte (sha256 de l'URL normalisée) reste en
 * clair pour retrouver les doublons : url_hash, nouvelle colonne sur les demandes, déjà présente sur les résultats.
 *
 * Réversible (down remet les URL en clair) et rejouable (une valeur déjà chiffrée ou déjà en clair est laissée).
 * Ne touche pas à updated_at. Sauvegarder la base et APP_KEY avant de migrer en production.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('erasure_requests', 'url_hash')) {
            Schema::table('erasure_requests', function (Blueprint $table) {
                $table->text('url')->change();
                $table->string('url_hash', 64)->nullable()->after('url');
                $table->index(['user_id', 'url_hash']);
            });
        }

        $normalizer = app(UrlNormalizer::class);
        $this->rewrite('erasure_requests', function (string $value) use ($normalizer) {
            if ($this->isEncrypted($value)) {
                return ['url_hash' => $normalizer->hash(Crypt::decryptString($value))];
            }

            return ['url' => Crypt::encryptString($value), 'url_hash' => $normalizer->hash($value)];
        });
        $this->rewrite('findings', fn (string $value) => $this->isEncrypted($value) ? null : ['url' => Crypt::encryptString($value)]);
    }

    public function down(): void
    {
        $decrypt = function (string $value) {
            try {
                return ['url' => Crypt::decryptString($value)];
            } catch (DecryptException) {
                return null;
            }
        };
        $this->rewrite('findings', $decrypt);
        $this->rewrite('erasure_requests', $decrypt);

        Schema::table('erasure_requests', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'url_hash']);
            $table->dropColumn('url_hash');
        });
        Schema::table('erasure_requests', function (Blueprint $table) {
            $table->string('url', 2048)->change();
        });
    }

    /**
     * @param  Closure(string): (array<string, string>|null)  $transform  colonnes à écrire, ou null pour ne rien changer
     */
    private function rewrite(string $table, Closure $transform): void
    {
        DB::table($table)->select(['id', 'url'])->chunkById(200, function ($rows) use ($table, $transform) {
            foreach ($rows as $row) {
                $changes = $transform((string) $row->url);
                if ($changes !== null) {
                    DB::table($table)->where('id', $row->id)->update($changes);
                }
            }
        });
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
