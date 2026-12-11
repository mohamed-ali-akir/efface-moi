<?php

namespace App\Services\Scanner;

use App\Enums\ScanStatus;
use App\Enums\ScanTrigger;
use App\Models\Scan;
use App\Notifications\ScanCompleted;
use App\Notifications\ScannerSourceDown;
use App\Services\Identity\Identity;
use App\Services\Monitoring\AdminAlerter;
use App\Services\Scanner\Sources\ScanSource;
use App\Services\Scanner\Sources\SourceSkippedException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Exécute un scan : interroge chaque source, enregistre les résultats, rédige le rapport.
 *
 * Robustesse : chaque source est isolée. Une source en panne est notée "failed" dans le rapport
 * et les autres continuent ; le scan n'est en échec que si TOUTES les sources utilisées ont échoué.
 */
class Scanner
{
    /** Échecs consécutifs d'une même source au-delà desquels les admins sont prévenus (une fois). */
    public const SOURCE_ALERT_AFTER = 3;

    /**
     * @param  iterable<ScanSource>  $sources  sources déclarées dans AppServiceProvider
     */
    public function __construct(
        private readonly iterable $sources,
        private readonly FindingRecorder $recorder,
    ) {}

    public function run(Scan $scan): void
    {
        // Idempotence : un scan déjà terminé (job rejoué) n'est pas relancé.
        if (! $scan->status->isActive()) {
            return;
        }

        // Recherche au nom d'un usager : seulement sous mandat en vigueur au moment de la recherche
        // (il a pu expirer ou être révoqué depuis la mise en file).
        $beneficiary = $scan->beneficiary;
        // En mode structure, on ne cherche que pour un usager sous mandat : un scan « pour soi » resté en file
        // (créé avant le passage en mode structure) échoue sans rien chercher.
        if (($beneficiary === null && config('app.mode') === 'structure') || ($beneficiary !== null && ! $beneficiary->hasValidMandate())) {
            $scan->forceFill(['status' => ScanStatus::Failed, 'report' => ['mandate' => ['status' => 'failed', 'error' => 'MandateInvalid']], 'finished_at' => now()])->save();

            return;
        }

        $scan->forceFill(['status' => ScanStatus::Running, 'started_at' => now()])->save();

        $identity = $beneficiary !== null ? Identity::forBeneficiary($beneficiary) : Identity::forUser($scan->user);
        $report = [];
        $candidates = [];

        foreach ($this->sources as $source) {
            $key = $source->key()->value;
            try {
                $found = $source->scan($identity);
                $candidates = [...$candidates, ...$found];
                $report[$key] = ['status' => 'ok', 'found' => count($found)];
                Cache::forget(self::failuresKey($key));
            } catch (SourceSkippedException) {
                $report[$key] = ['status' => 'skipped'];
            } catch (Throwable $e) {
                // Journal : la source et le type d'erreur seulement, jamais l'identité recherchée.
                Log::warning('Source du scanner en échec', ['source' => $key, 'error' => $e::class, 'scan' => $scan->id]);
                $report[$key] = ['status' => 'failed', 'error' => class_basename($e)];
                $this->countFailure($key, class_basename($e));
            }
        }

        $new = $this->recorder->record($scan->user, $scan, $candidates);

        $used = array_filter($report, fn (array $r) => $r['status'] !== 'skipped');
        $allFailed = $used !== [] && array_filter($used, fn (array $r) => $r['status'] === 'ok') === [];

        $scan->forceFill([
            'status' => $allFailed ? ScanStatus::Failed : ScanStatus::Completed,
            'report' => $report,
            'new_findings_count' => $new,
            'finished_at' => now(),
        ])->save();

        // Scan automatique : l'utilisateur n'est pas devant l'écran, on le prévient s'il y a du nouveau.
        if ($scan->trigger === ScanTrigger::Scheduled && $new > 0) {
            $scan->user->notify(new ScanCompleted($scan));
        }
    }

    /**
     * Compte les échecs consécutifs de la source (remis à zéro au premier succès). Au 3e, les admins
     * opérationnels reçoivent une alerte (e-mail, et webhook s'il est configuré) ; pas d'autre alerte tant que
     * la source n'a pas refonctionné.
     */
    private function countFailure(string $key, string $error): void
    {
        // add() d'abord : certains magasins (base de données) n'incrémentent pas une clé absente.
        Cache::add(self::failuresKey($key), 0, now()->addDays(30));
        $failures = (int) Cache::increment(self::failuresKey($key));
        if ($failures === self::SOURCE_ALERT_AFTER) {
            app(AdminAlerter::class)->alert(
                'scanner_source_down',
                ['source' => $key, 'failures' => $failures, 'error' => $error],
                new ScannerSourceDown($key, $failures, $error),
            );
        }
    }

    private static function failuresKey(string $key): string
    {
        return 'scanner-source-failures:'.$key;
    }
}
