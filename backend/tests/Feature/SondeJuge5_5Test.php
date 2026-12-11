<?php

use App\Enums\DataType;
use App\Enums\FindingSource;
use App\Enums\FindingStatus;
use App\Enums\ScanTrigger;
use App\Models\Beneficiary;
use App\Models\Finding;
use App\Models\Mandate;
use App\Models\User;
use App\Services\Identity\Identity;
use App\Services\Scanner\Candidate;
use App\Services\Scanner\FindingRecorder;
use App\Services\Scanner\Scanner;
use App\Services\Scanner\Sources\ScanSource;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('n\'écrase ni ne mélange les résultats de scan de deux usagers différents qui apparaissent sur la même page', function () {
    config(['app.mode' => 'structure']);
    Storage::fake('local');

    $agent = User::factory()->create(['email_verified_at' => now()]);
    $nadia = Beneficiary::factory()->for($agent)->create(['first_name' => 'Nadia', 'last_name' => 'Benali']);
    $karim = Beneficiary::factory()->for($agent)->create(['first_name' => 'Karim', 'last_name' => 'Mansour']);

    foreach ([$nadia, $karim] as $beneficiary) {
        Mandate::store(
            $beneficiary,
            UploadedFile::fake()->createWithContent('mandat.pdf', "%PDF-1.4\n%%EOF\n"),
            now()->subDays(5)->toDateString(),
            now()->addYear()->toDateString(),
        );
    }

    $sharedUrl = 'https://annuaire.exemple.test/entreprise-commune';
    $source = new class($sharedUrl) implements ScanSource
    {
        public function __construct(private string $url) {}

        public function key(): FindingSource
        {
            return FindingSource::CompanyRegistry;
        }

        public function scan(Identity $identity): array
        {
            return [new Candidate(
                source: FindingSource::CompanyRegistry,
                url: $this->url,
                title: 'Fiche '.$identity->firstName,
                snippet: $identity->fullName(),
                dataTypes: [DataType::Name],
                confidence: 80,
            )];
        }
    };

    $scanner = new Scanner([$source], app(FindingRecorder::class));

    $scanNadia = $agent->scans()->create(['trigger' => ScanTrigger::Manual, 'beneficiary_id' => $nadia->id]);
    $scanner->run($scanNadia);

    $findingNadia = Finding::sole();
    $this->actingAs($agent)
        ->patchJson("/api/findings/{$findingNadia->id}", ['status' => FindingStatus::Confirmed->value])
        ->assertOk();

    $scanKarim = $agent->scans()->create(['trigger' => ScanTrigger::Manual, 'beneficiary_id' => $karim->id]);
    $scanner->run($scanKarim);

    $exportNadia = $this->actingAs($agent)->getJson("/api/beneficiaries/{$nadia->id}/export")->assertOk()->json();
    $exportKarim = $this->actingAs($agent)->getJson("/api/beneficiaries/{$karim->id}/export")->assertOk()->json();

    expect(collect($exportNadia['findings'])->pluck('url')->all())->toContain($sharedUrl)
        ->and(collect($exportKarim['findings'])->pluck('url')->all())->toContain($sharedUrl)
        ->and(collect($exportKarim['findings'])->pluck('title')->all())->not->toContain('Fiche Nadia');
});
