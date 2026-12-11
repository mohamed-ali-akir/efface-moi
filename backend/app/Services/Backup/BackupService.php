<?php

namespace App\Services\Backup;

use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Sauvegarde et restauration de l'instance : toutes les tables (sauf les éphémères) et les mandats.
 *
 * Les lignes sont copiées telles qu'en base : les colonnes chiffrées par APP_KEY restent chiffrées dans la
 * sauvegarde, qui est elle-même compressée puis chiffrée par BACKUP_KEY (AES-256-GCM). APP_KEY n'est jamais
 * écrite dans la sauvegarde : seul un « témoin » chiffré avec elle permet, à la restauration, de vérifier que
 * l'instance a la même clé (sinon les colonnes chiffrées seraient illisibles).
 */
class BackupService
{
    public const FORMAT = 1;

    private const KEY_CHECK = 'efface-moi-backup';

    /** Contenu chiffré d'une sauvegarde complète. */
    public function dump(): string
    {
        $tables = [];
        foreach ($this->tables() as $table) {
            $tables[$table] = DB::table($table)->orderBy($this->orderColumn($table))->get()
                ->map(fn (object $row) => (array) $row)->all();
        }

        $disk = Storage::disk('local');
        $files = [];
        foreach ((array) config('backup.file_directories') as $directory) {
            foreach ($disk->allFiles((string) $directory) as $path) {
                $files[$path] = base64_encode((string) $disk->get($path));
            }
        }

        $plain = json_encode([
            'format' => self::FORMAT,
            'created_at' => now()->toIso8601String(),
            'migrations' => $this->migrations(),
            'key_check' => Crypt::encryptString(self::KEY_CHECK),
            'tables' => $tables,
            'files' => $files,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        // Garde-fou : la clé de l'application ne doit figurer nulle part dans la sauvegarde.
        $appKey = (string) config('app.key');
        $rawKey = str_starts_with($appKey, 'base64:') ? (string) base64_decode(substr($appKey, 7), true) : $appKey;
        if ($appKey !== '' && (str_contains($plain, $appKey) || ($rawKey !== '' && str_contains($plain, $rawKey)))) {
            throw new RuntimeException('APP_KEY trouvée dans la sauvegarde : sauvegarde annulée.');
        }

        return $this->encrypter()->encryptString((string) gzencode($plain, 9));
    }

    /**
     * Remplace le contenu de la base et des mandats par ceux de la sauvegarde.
     *
     * @return array{tables: int, rows: int, files: int}
     */
    public function restore(string $encrypted): array
    {
        try {
            $plain = gzdecode($this->encrypter()->decryptString($encrypted));
        } catch (Throwable) {
            throw new RuntimeException('Sauvegarde illisible : BACKUP_KEY différente de celle de la sauvegarde, ou fichier abîmé.');
        }
        /** @var array{format: int, migrations: list<string>, key_check: string, tables: array<string, list<array<string, mixed>>>, files: array<string, string>} $data */
        $data = json_decode((string) $plain, true, flags: JSON_THROW_ON_ERROR);

        if ($data['format'] !== self::FORMAT) {
            throw new RuntimeException('Format de sauvegarde inconnu.');
        }
        try {
            $sameKey = Crypt::decryptString($data['key_check']) === self::KEY_CHECK;
        } catch (Throwable) {
            $sameKey = false;
        }
        if (! $sameKey) {
            throw new RuntimeException('APP_KEY de cette instance différente de celle de la sauvegarde : les données chiffrées '
                .'seraient illisibles. Remettez l\'APP_KEY d\'origine dans le .env, puis recommencez.');
        }
        if ($data['migrations'] !== $this->migrations()) {
            throw new RuntimeException('Schéma différent de celui de la sauvegarde : lancez « php artisan migrate » avec la même '
                .'version de l\'application que celle qui a sauvegardé, puis recommencez.');
        }

        // Avant toute écriture : un fichier de l'archive ne peut viser qu'un des dossiers sauvegardés
        // (pas de « .. », pas de chemin absolu, pas le dossier des sauvegardes lui-même).
        $directories = array_map(fn ($d) => rtrim((string) $d, '/').'/', (array) config('backup.file_directories'));
        foreach (array_keys($data['files']) as $path) {
            $path = (string) $path;
            $allowed = ! str_contains($path, '..') && ! str_contains($path, '\\') && ! str_starts_with($path, '/')
                && collect($directories)->contains(fn (string $d) => str_starts_with($path, $d) && strlen($path) > strlen($d));
            if (! $allowed) {
                throw new RuntimeException('Sauvegarde refusée : fichier hors des dossiers sauvegardés ('.$path.').');
            }
        }

        $tables = array_values(array_filter(array_keys($data['tables']), fn (string $t) => $t !== 'migrations'));
        $order = $this->insertionOrder($tables);
        $rows = 0;

        Schema::disableForeignKeyConstraints();
        try {
            DB::transaction(function () use ($order, $data, &$rows) {
                foreach (array_reverse($order) as $table) {
                    DB::table($table)->delete();
                }
                foreach ($order as $table) {
                    foreach (array_chunk($data['tables'][$table], 200) as $chunk) {
                        DB::table($table)->insert($chunk);
                        $rows += count($chunk);
                    }
                }
            });
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        $disk = Storage::disk('local');
        foreach ((array) config('backup.file_directories') as $directory) {
            $disk->deleteDirectory((string) $directory);
        }
        foreach ($data['files'] as $path => $content) {
            $disk->put($path, (string) base64_decode($content, true));
        }

        return ['tables' => count($order), 'rows' => $rows, 'files' => count($data['files'])];
    }

    /** Nom de fichier horodaté d'une nouvelle sauvegarde. */
    public static function fileName(): string
    {
        return 'efface-moi-'.now()->format('Ymd-His').'-'.Str::lower(Str::random(6)).'.backup';
    }

    private function encrypter(): Encrypter
    {
        $key = (string) config('backup.key');
        $raw = str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7), true) : false;
        if ($raw === false || strlen($raw) !== 32) {
            throw new RuntimeException('BACKUP_KEY absente ou invalide : générez-la avec « php artisan backup:key » et gardez-en une copie hors du serveur.');
        }

        return new Encrypter($raw, 'aes-256-gcm');
    }

    /** @return list<string> */
    private function tables(): array
    {
        $skip = (array) config('backup.skip_tables');

        return collect(Schema::getTables())->pluck('name')
            ->reject(fn (string $t) => in_array($t, $skip, true) || str_starts_with($t, 'sqlite_'))
            ->sort()->values()->all();
    }

    /** @return list<string> */
    private function migrations(): array
    {
        return DB::table('migrations')->orderBy('migration')->pluck('migration')->map(fn ($m) => (string) $m)->all();
    }

    private function orderColumn(string $table): string
    {
        $columns = Schema::getColumnListing($table);

        return in_array('id', $columns, true) ? 'id' : $columns[0];
    }

    /**
     * Ordre d'insertion : une table après celles qu'elle référence (clés étrangères), pour que la restauration
     * marche aussi là où les contraintes ne peuvent pas être suspendues (SQLite dans une transaction).
     *
     * @param  list<string>  $tables
     * @return list<string>
     */
    private function insertionOrder(array $tables): array
    {
        $deps = [];
        foreach ($tables as $table) {
            $deps[$table] = collect(Schema::getForeignKeys($table))->pluck('foreign_table')
                ->filter(fn ($t) => $t !== $table && in_array($t, $tables, true))->unique()->values()->all();
        }

        $order = [];
        while ($deps !== []) {
            $ready = array_keys(array_filter($deps, fn (array $d) => array_diff($d, $order) === []));
            if ($ready === []) {
                // Cycle de références : le reste dans l'ordre alphabétique (contraintes suspendues).
                $ready = array_keys($deps);
            }
            sort($ready);
            foreach ($ready as $table) {
                $order[] = $table;
                unset($deps[$table]);
            }
        }

        return $order;
    }
}
