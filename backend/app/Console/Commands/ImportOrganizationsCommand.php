<?php

namespace App\Console\Commands;

use App\Enums\OrganizationCategory;
use App\Models\Organization;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Importe un CSV de contacts d'organismes DÉJÀ vérifiés par un humain.
 *
 * En-tête attendu : name,domain,category,privacy_email,privacy_form_url,dpo_name,contact_source_url,verified_at
 * Une ligne sans page source (contact_source_url) ou sans date de vérification (verified_at) est rejetée :
 * un contact dont on ne sait pas d'où il vient ni quand il a été relevé ne doit pas servir à un envoi.
 * Les organismes existants (même domaine) sont mis à jour.
 */
class ImportOrganizationsCommand extends Command
{
    protected $signature = 'organizations:import {file : chemin du fichier CSV}';

    protected $description = 'Importe un CSV de contacts d\'organismes vérifiés (source et date obligatoires)';

    private const COLUMNS = ['name', 'domain', 'category', 'privacy_email', 'privacy_form_url', 'dpo_name', 'contact_source_url', 'verified_at'];

    public function handle(): int
    {
        $path = (string) $this->argument('file');
        $handle = is_readable($path) ? fopen($path, 'r') : false;
        if ($handle === false) {
            $this->error("Fichier illisible : {$path}");

            return self::FAILURE;
        }

        $header = array_map(fn ($c) => trim((string) $c, " \t\n\r\0\x0B\u{FEFF}"), fgetcsv($handle, escape: '') ?: []);
        if (array_diff(self::COLUMNS, $header) !== []) {
            fclose($handle);
            $this->error('En-tête attendu : '.implode(',', self::COLUMNS));

            return self::FAILURE;
        }

        [$imported, $rejected, $line] = [0, 0, 1];
        while (($row = fgetcsv($handle, escape: '')) !== false) {
            $line++;
            if ($row === [null]) {
                continue;
            }
            // Virgule non protégée par des guillemets, colonne oubliée : la ligne serait lue décalée.
            if (count($row) !== count($header)) {
                $rejected++;
                $this->warn("Ligne {$line} rejetée : ".count($row).' colonnes au lieu de '.count($header).' (une valeur contenant une virgule doit être entre guillemets).');

                continue;
            }
            $values = array_map(fn ($v) => ($v = trim((string) $v)) === '' ? null : $v, array_combine($header, $row));

            $validator = Validator::make($values, [
                'name' => ['required', 'string', 'max:255'],
                'domain' => ['required', 'string', 'max:255', 'regex:/^[a-z0-9.-]+\.[a-z]{2,}$/'],
                'category' => ['required', Rule::enum(OrganizationCategory::class)],
                'privacy_email' => ['nullable', 'email', 'max:255', 'required_without:privacy_form_url'],
                'privacy_form_url' => ['nullable', 'url:https,http', 'max:2048', 'required_without:privacy_email'],
                'dpo_name' => ['nullable', 'string', 'max:255'],
                'contact_source_url' => ['required', 'url:https,http', 'max:2048'],
                'verified_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            ]);
            if ($validator->fails()) {
                $rejected++;
                $this->warn("Ligne {$line} rejetée : ".implode(' ', $validator->errors()->all()));

                continue;
            }

            try {
                $organization = Organization::firstOrNew(['domain' => $values['domain']]);
                $organization->forceFill([
                    'name' => $values['name'],
                    'category' => $values['category'],
                    'privacy_email' => $values['privacy_email'],
                    'privacy_form_url' => $values['privacy_form_url'],
                    'dpo_name' => $values['dpo_name'],
                    'contact_source_url' => $values['contact_source_url'],
                    'verified_at' => Carbon::createFromFormat('Y-m-d', (string) $values['verified_at'])->startOfDay(),
                    'verified_by' => null,
                ]);
                $organization->user_created ??= false;
                $organization->save();
                $imported++;
            } catch (Throwable $e) {
                $rejected++;
                $this->warn("Ligne {$line} rejetée : ".$e->getMessage());
            }
        }
        fclose($handle);

        $this->info("{$imported} organisme(s) importé(s), {$rejected} ligne(s) rejetée(s).");

        return $rejected > 0 ? self::FAILURE : self::SUCCESS;
    }
}
