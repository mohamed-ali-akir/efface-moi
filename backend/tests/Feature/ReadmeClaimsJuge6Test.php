<?php

use App\Enums\FindingSource;
use App\Enums\ScanStatus;
use App\Enums\ScanTrigger;
use App\Models\User;
use App\Services\Identity\Identity;
use App\Services\Scanner\FindingRecorder;
use App\Services\Scanner\Scanner;
use App\Services\Scanner\Sources\ScanSource;

/*
 * README : « les recherches automatiques sont coupées en mode structure ». Un scan « pour soi » resté en file
 * (créé avant le passage en mode structure) ne doit lancer aucune recherche.
 */

it('en mode structure, un scan sans usager resté en file échoue sans interroger aucune source', function () {
    $agent = User::factory()->create(['email_verified_at' => now()]);
    $scan = $agent->scans()->create(['trigger' => ScanTrigger::Scheduled]);
    config(['app.mode' => 'structure']);

    $calls = 0;
    $source = new class($calls) implements ScanSource
    {
        public function __construct(private int &$calls) {}

        public function key(): FindingSource
        {
            return FindingSource::WebSearch;
        }

        public function scan(Identity $identity): array
        {
            $this->calls++;

            return [];
        }
    };

    (new Scanner([$source], app(FindingRecorder::class)))->run($scan);

    expect($calls)->toBe(0)
        ->and($scan->fresh()->status)->toBe(ScanStatus::Failed);
});
