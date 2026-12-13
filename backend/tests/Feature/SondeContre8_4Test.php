<?php

use App\Models\Beneficiary;
use App\Models\ErasureRequest;
use App\Models\Mandate;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

it('sonde C8.4 : un brouillon abandonné ne garde pas le dossier au-delà de 24 mois sans activité (modèle de mandat, art. 4.5)', function () {
    Storage::fake(Mandate::DISK);
    config(['app.mode' => 'structure', 'retention.beneficiaries_months' => 24, 'retention.mandates_months' => 12]);
    $agent = User::factory()->create(['last_login_at' => now()]);
    $beneficiary = Beneficiary::factory()->for($agent)->create();
    $mandate = Mandate::store($beneficiary, UploadedFile::fake()->createWithContent('m.pdf', "%PDF-1.4\n%%EOF\n"),
        now()->subMonths(42)->toDateString(), now()->subMonths(30)->toDateString());
    // Brouillon préparé il y a 31 mois, jamais envoyé ; il ne peut plus l'être (mandat échu depuis 30 mois).
    $draft = ErasureRequest::factory()->for($agent)->create(['beneficiary_id' => $beneficiary->id]);
    DB::table('erasure_requests')->where('id', $draft->id)->update(['created_at' => now()->subMonths(31), 'updated_at' => now()->subMonths(31)]);
    DB::table('mandates')->where('id', $mandate->id)->update(['created_at' => now()->subMonths(42), 'updated_at' => now()->subMonths(42)]);
    DB::table('beneficiaries')->where('id', $beneficiary->id)->update(['created_at' => now()->subMonths(42), 'updated_at' => now()->subMonths(42)]);

    $prunable = (new Beneficiary)->prunable()->pluck('id')->all();
    expect(in_array($beneficiary->id, $prunable, true))
        ->toBeTrue('dossier sans activité depuis 30 mois conservé indéfiniment par un brouillon '.$draft->fresh()->status->value);
});
