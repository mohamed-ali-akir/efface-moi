<?php

use App\Enums\RequestStatus;
use App\Models\Beneficiary;
use App\Models\ErasureRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

/*
 * Tenue en charge : le nombre de requêtes SQL d'une page ou d'une tâche planifiée ne dépend pas du nombre de
 * demandes (pas de N+1). Chaque test mesure deux volumes et compare.
 */

/** @return array{0: int, 1: int} nombre total de requêtes et nombre de SELECT pendant $run */
function countQueries(Closure $run): array
{
    $all = 0;
    $selects = 0;
    DB::listen(function ($query) use (&$all, &$selects) {
        $all++;
        if (preg_match('/^\s*select/i', $query->sql) === 1) {
            $selects++;
        }
    });
    $run();
    DB::flushQueryLog();

    return [$all, $selects];
}

/** $count demandes pour l'agent, réparties sur plusieurs statuts et dossiers d'usagers, insérées en lot. */
function seedRequests(User $agent, int $count, RequestStatus $status = RequestStatus::Sent, string $due = '+20 days'): void
{
    $beneficiary = Beneficiary::factory()->for($agent)->create();
    $template = ErasureRequest::factory()->for($agent)->manual()->status($status, '-40 days', $due)
        ->create(['beneficiary_id' => $beneficiary->id]);
    $row = collect($template->getAttributes())->except('id')->all();
    foreach (array_chunk(range(2, $count), 250) as $chunk) {
        DB::table('erasure_requests')->insert(array_map(fn () => $row, $chunk));
    }
}

it('[D6.a] requests:check-deadlines traite 20 agents et 5 000 demandes par lots, sans une lecture par demande', function () {
    // File « null » : les 5 030 alertes sont jetées au lieu d'être gardées en mémoire par Queue::fake().
    config(['queue.default' => 'null']);
    $agents = User::factory()->count(20)->create(['email_verified_at' => now()]);

    $agents->take(2)->each(fn (User $a) => seedRequests($a, 15, RequestStatus::Sent, '-1 day'));
    [, $fewSelects] = countQueries(fn () => $this->artisan('requests:check-deadlines')->assertSuccessful());
    expect(ErasureRequest::where('status', RequestStatus::Overdue)->count())->toBe(30);

    // 5 000 demandes échues : plusieurs lots de lazyById (1 000 par lot), donc le passage d'un lot à l'autre est exercé.
    $agents->each(fn (User $a) => seedRequests($a, 250, RequestStatus::Sent, '-1 day'));
    [$manyAll, $manySelects] = countQueries(fn () => $this->artisan('requests:check-deadlines')->assertSuccessful());
    $batches = (int) ceil(5000 / 1000);

    expect(ErasureRequest::where('status', RequestStatus::Overdue)->count())->toBe(5030)
        // Lectures : au plus 3 par lot (demandes, agents, organismes), jamais une par demande.
        ->and($manySelects)->toBeLessThanOrEqual($fewSelects + 3 * $batches)
        ->and($manySelects)->toBeLessThan(60)
        // Écritures : statut et ligne d'historique de chaque demande, rien de plus (au plus 4 requêtes par demande
        // avec la transaction et sa validation).
        ->and($manyAll)->toBeLessThanOrEqual(5000 * 4 + $manySelects + 5);
})->group('D6.a');

it('[D6.b] pages de liste et tableaux de bord : même nombre de requêtes pour 10 ou 300 demandes', function () {
    config(['app.mode' => 'structure']);
    $admin = User::factory()->admin()->create(['email_verified_at' => now()]);
    $agent = User::factory()->create(['email_verified_at' => now()]);
    User::factory()->count(18)->create(['email_verified_at' => now()]);
    $pages = [
        [$agent, '/api/requests'],
        [$agent, '/api/requests?status=overdue'],
        [$agent, '/api/dashboard'],
        [$agent, '/api/beneficiaries'],
        [$admin, '/api/admin/dashboard'],
        [$admin, '/api/admin/users'],
    ];
    $measure = function () use ($pages) {
        $counts = [];
        foreach ($pages as [$user, $url]) {
            [$all] = countQueries(fn () => $this->actingAs($user)->getJson($url)->assertOk());
            $counts[$url] = $all;
        }

        return $counts;
    };

    seedRequests($agent, 5);
    seedRequests($agent, 5, RequestStatus::Overdue, '-3 days');
    $few = $measure();

    foreach (range(1, 10) as $i) {
        seedRequests($agent, 15);
        seedRequests($agent, 15, RequestStatus::Overdue, '-3 days');
    }
    expect(ErasureRequest::count())->toBe(310);
    $many = $measure();

    expect($many)->toBe($few);
})->group('D6.b');
