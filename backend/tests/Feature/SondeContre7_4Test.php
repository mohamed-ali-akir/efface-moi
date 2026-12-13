<?php

use App\Models\Beneficiary;
use App\Models\Mandate;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

it('sonde 4 : un dossier dont le mandat vient d\'expirer n\'est pas purgé (le mandat est gardé mandates_months)', function () {
    Storage::fake(Mandate::DISK);
    config(['retention.beneficiaries_months' => 24, 'retention.mandates_months' => 12]);

    $this->travelTo(Carbon::create(2023, 12, 1, 9, 0));
    $agent = User::factory()->create();
    $beneficiary = Beneficiary::factory()->for($agent)->create();
    $mandate = Mandate::store(
        $beneficiary,
        UploadedFile::fake()->createWithContent('mandat.pdf', "%PDF-1.4\n%%EOF\n"),
        '2023-12-01',
        '2026-12-05',
    );

    $this->travelTo(Carbon::create(2026, 12, 12, 9, 0)); // mandat échu depuis 7 jours
    $this->artisan('model:prune', ['--model' => [Beneficiary::class]])->assertSuccessful();

    expect(Beneficiary::find($beneficiary->id))->not->toBeNull()
        ->and(Mandate::find($mandate->id))->not->toBeNull()
        ->and(Storage::disk(Mandate::DISK)->exists($mandate->path))->toBeTrue();
});
