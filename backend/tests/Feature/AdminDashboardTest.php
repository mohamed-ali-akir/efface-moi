<?php

use App\Enums\RequestStatus;
use App\Models\Beneficiary;
use App\Models\ErasureRequest;
use App\Models\Mandate;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/*
 * Tableau de bord de la structure (admins) : charge par agent, délais dépassés, mandats qui expirent sous 30 jours,
 * contacts à revérifier ; export CSV de l'activité sans donnée personnelle d'usager.
 */

function dashboardMandate(Beneficiary $beneficiary, string $expiresOn): Mandate
{
    return Mandate::store($beneficiary, UploadedFile::fake()->createWithContent('mandat.pdf', "%PDF-1.4\n%%EOF\n"),
        now()->subDays(10)->toDateString(), $expiresOn);
}

/** @return array{admin: User, camille: User, sacha: User, b1: Beneficiary, b2: Beneficiary, overdue: ErasureRequest} */
function dashboardWorld(): array
{
    config(['app.mode' => 'structure']);
    $admin = User::factory()->admin()->create(['email_verified_at' => now(), 'name' => 'Alix Admin']);
    $camille = User::factory()->create(['email_verified_at' => now(), 'name' => 'Camille Agent']);
    $sacha = User::factory()->create(['email_verified_at' => now(), 'name' => 'Sacha Agent', 'deactivated_at' => now()]);

    $b1 = Beneficiary::factory()->for($camille)->create(['first_name' => 'Dominique', 'last_name' => 'Secret', 'email' => 'dominique@usager.test']);
    $b2 = Beneficiary::factory()->for($camille)->create();
    Beneficiary::factory()->for($sacha)->create();

    $overdue = ErasureRequest::factory()->for($camille)->manual()->status(RequestStatus::Overdue, '-40 days', '-5 days')
        ->create(['beneficiary_id' => $b1->id, 'url' => 'https://annuaire.test/dominique-secret']);
    ErasureRequest::factory()->for($camille)->manual()->status(RequestStatus::Sent)->create(['beneficiary_id' => $b2->id]);
    ErasureRequest::factory()->for($camille)->manual()->status(RequestStatus::Closed)->create(['beneficiary_id' => $b2->id]);
    ErasureRequest::factory()->for($camille)->manual()->create(['beneficiary_id' => $b2->id]); // brouillon

    dashboardMandate($b1, now()->addDays(12)->toDateString());   // expire bientôt
    dashboardMandate($b2, now()->addDays(90)->toDateString());   // non
    $revoked = dashboardMandate($b2, now()->addDays(5)->toDateString());
    $revoked->forceFill(['revoked_at' => now()])->save();         // révoqué : non

    organization(['name' => 'Vieux Contact', 'privacy_email' => 'dpo@vieux.test'])->forceFill(['verified_at' => now()->subMonths(13)])->save();
    organization(['name' => 'Contact Récent', 'privacy_email' => 'dpo@recent.test'])->forceFill(['verified_at' => now()->subMonths(2)])->save();

    return compact('admin', 'camille', 'sacha', 'b1', 'b2', 'overdue');
}

it('[A7.a] dossiers et demandes par agent, délais dépassés, mandats qui expirent sous 30 jours, contacts à revérifier', function () {
    $w = dashboardWorld();

    $data = $this->actingAs($w['admin'])->getJson('/api/admin/dashboard')->assertOk()->json();

    expect(collect($data['agents'])->keyBy('id')->map(fn ($a) => [$a['name'], $a['active'], $a['beneficiaries'], $a['open_requests'], $a['overdue_requests']])->all())
        ->toBe([
            $w['admin']->id => ['Alix Admin', true, 0, 0, 0],
            $w['camille']->id => ['Camille Agent', true, 2, 2, 1],
            $w['sacha']->id => ['Sacha Agent', false, 1, 0, 0],
        ])
        ->and($data['overdue'])->toHaveCount(1)
        ->and($data['overdue'][0])->toMatchArray(['request_id' => $w['overdue']->id, 'beneficiary_id' => $w['b1']->id, 'agent_id' => $w['camille']->id])
        ->and($data['expiring_mandates'])->toHaveCount(1)
        ->and($data['expiring_mandates'][0])->toMatchArray(['beneficiary_id' => $w['b1']->id, 'agent_id' => $w['camille']->id,
            'expires_on' => now()->addDays(12)->toDateString()])
        ->and(collect($data['contacts_to_reverify'])->pluck('name')->all())->toBe(['Vieux Contact']);
})->group('A7.a');

it('[A7.a] réservé aux admins, sans aucune donnée personnelle d\'usager, à nombre de requêtes SQL borné', function () {
    $w = dashboardWorld();
    $this->actingAs($w['camille'])->getJson('/api/admin/dashboard')->assertForbidden();

    $queries = 0;
    DB::listen(function () use (&$queries) {
        $queries++;
    });
    $body = $this->actingAs($w['admin'])->getJson('/api/admin/dashboard')->assertOk()->getContent();
    $few = $queries;

    // Dix fois plus de dossiers : autant de requêtes.
    foreach (range(1, 10) as $i) {
        $b = Beneficiary::factory()->for($w['camille'])->create();
        ErasureRequest::factory()->for($w['camille'])->manual()->status(RequestStatus::Overdue, '-40 days', '-1 day')->create(['beneficiary_id' => $b->id]);
        dashboardMandate($b, now()->addDays(3)->toDateString());
    }
    $queries = 0;
    $this->actingAs($w['admin'])->getJson('/api/admin/dashboard')->assertOk();

    expect($queries)->toBe($few)
        ->and($body)->not->toContain('Dominique')->not->toContain('Secret')->not->toContain('dominique@usager.test')
        ->not->toContain('annuaire.test');
})->group('A7.a');

it('[A7.b] export CSV de l\'activité : une ligne par demande, identifiants seulement, rien sur l\'usager', function () {
    $w = dashboardWorld();
    $this->actingAs($w['camille'])->get('/api/admin/dashboard/activity.csv')->assertForbidden();

    $response = $this->actingAs($w['admin'])->get('/api/admin/dashboard/activity.csv')->assertOk();
    $csv = $response->streamedContent();
    $lines = array_values(array_filter(explode("\n", $csv)));

    expect($response->headers->get('Content-Type'))->toContain('text/csv')
        ->and($response->headers->get('Content-Disposition'))->toContain('activite-')
        ->and($lines[0])->toBe('demande;dossier;agent;organisme;type;canal;statut;creee_le;envoyee_le;echeance;modifiee_le')
        ->and($lines)->toHaveCount(1 + ErasureRequest::count());

    $row = str_getcsv($lines[1 + ErasureRequest::orderBy('id')->pluck('id')->search($w['overdue']->id)], ';', '"', '');
    expect(array_slice($row, 0, 3))->toBe([(string) $w['overdue']->id, (string) $w['b1']->id, (string) $w['camille']->id])
        ->and($row[6])->toBe('overdue')
        ->and($csv)->not->toContain('Dominique')->not->toContain('Secret')->not->toContain('dominique@usager.test')
        ->not->toContain('annuaire.test')->not->toContain('Camille Agent');
})->group('A7.b');
