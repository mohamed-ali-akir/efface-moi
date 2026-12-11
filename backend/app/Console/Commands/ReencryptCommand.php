<?php

namespace App\Console\Commands;

use App\Models\Mandate;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ReflectionClass;

/**
 * Rotation de la clé de chiffrement. Procédure :
 *   1. sauvegarde (php artisan backup:run) ;
 *   2. dans le .env : APP_PREVIOUS_KEYS=<ancienne APP_KEY>, APP_KEY=<nouvelle clé> (php artisan key:generate --show) ;
 *   3. php artisan security:reencrypt : chaque colonne chiffrée et chaque fichier de mandat est relu (l'ancienne
 *      clé reste acceptée en lecture) puis réécrit avec la nouvelle ;
 *   4. une fois la commande terminée sans erreur et les files d'attente vides, retirer APP_PREVIOUS_KEYS.
 *
 * Les colonnes sont celles qui portent un cast « encrypted » dans app/Models : une colonne chiffrée ajoutée plus
 * tard est prise en compte sans toucher à cette commande. Rejouable : une valeur déjà sous la nouvelle clé est
 * laissée telle quelle, donc une commande interrompue peut être relancée.
 */
#[Signature('security:reencrypt {--dry-run : compte seulement ce qui serait rechiffré}')]
#[Description('Rechiffre toutes les données avec APP_KEY après une rotation (ancienne clé dans APP_PREVIOUS_KEYS)')]
class ReencryptCommand extends Command
{
    public function handle(): int
    {
        $current = $this->currentKeyEncrypter();
        $dryRun = (bool) $this->option('dry-run');
        $rewritten = 0;
        $unreadable = 0;

        foreach (self::encryptedColumns() as $table => $columns) {
            $count = 0;
            DB::table($table)->select(['id', ...$columns])->chunkById(200, function ($rows) use ($table, $columns, $current, $dryRun, &$count, &$unreadable) {
                foreach ($rows as $row) {
                    $changes = [];
                    foreach ($columns as $column) {
                        $value = $row->{$column};
                        if ($value === null || $this->readable($current, (string) $value)) {
                            continue;
                        }
                        try {
                            $changes[$column] = $current->encryptString(Crypt::decryptString((string) $value));
                        } catch (DecryptException) {
                            $unreadable++;
                            $this->error("{$table}.{$column} n°{$row->id} : illisible avec APP_KEY et APP_PREVIOUS_KEYS.");
                        }
                    }
                    if ($changes !== []) {
                        $count++;
                        if (! $dryRun) {
                            DB::table($table)->where('id', $row->id)->update($changes);
                        }
                    }
                }
            });
            if ($count > 0) {
                $this->line("{$table} : {$count} ligne(s) ".($dryRun ? 'à rechiffrer' : 'rechiffrée(s)').' ('.implode(', ', $columns).').');
            }
            $rewritten += $count;
        }

        $disk = Storage::disk(Mandate::DISK);
        $files = 0;
        foreach ($disk->allFiles('mandates') as $path) {
            $content = (string) $disk->get($path);
            if ($this->readable($current, $content)) {
                continue;
            }
            try {
                $plain = Crypt::decryptString($content);
            } catch (DecryptException) {
                $unreadable++;
                $this->error("Mandat {$path} : illisible avec APP_KEY et APP_PREVIOUS_KEYS.");

                continue;
            }
            $files++;
            if (! $dryRun) {
                $disk->put($path, $current->encryptString($plain));
            }
        }
        if ($files > 0) {
            $this->line("mandats : {$files} fichier(s) ".($dryRun ? 'à rechiffrer.' : 'rechiffré(s).'));
        }

        if ($unreadable > 0) {
            $this->error("{$unreadable} valeur(s) illisible(s) : gardez APP_PREVIOUS_KEYS et vérifiez les clés.");

            return self::FAILURE;
        }

        $this->info(($dryRun ? 'À rechiffrer : ' : 'Rechiffré : ')."{$rewritten} ligne(s), {$files} mandat(s). "
            .($dryRun ? '' : 'Tout est sous APP_KEY : APP_PREVIOUS_KEYS peut être retirée une fois les files d\'attente vides.'));

        return self::SUCCESS;
    }

    /**
     * Table => colonnes chiffrées, lues dans les casts « encrypted… » des modèles de app/Models.
     *
     * @return array<string, list<string>>
     */
    public static function encryptedColumns(): array
    {
        $columns = [];
        foreach (glob(app_path('Models/*.php')) ?: [] as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');
            if (! class_exists($class) || ! is_subclass_of($class, Model::class) || (new ReflectionClass($class))->isAbstract()) {
                continue;
            }
            /** @var Model $model */
            $model = new $class;
            foreach ($model->getCasts() as $column => $cast) {
                if (Str::startsWith($cast, 'encrypted')) {
                    $columns[$model->getTable()][] = $column;
                }
            }
        }
        ksort($columns);

        return $columns;
    }

    private function currentKeyEncrypter(): Encrypter
    {
        $key = (string) config('app.key');
        if (str_starts_with($key, 'base64:')) {
            $key = (string) base64_decode(substr($key, 7), true);
        }

        return new Encrypter($key, (string) config('app.cipher'));
    }

    private function readable(Encrypter $encrypter, string $value): bool
    {
        try {
            $encrypter->decryptString($value);

            return true;
        } catch (DecryptException) {
            return false;
        }
    }
}
