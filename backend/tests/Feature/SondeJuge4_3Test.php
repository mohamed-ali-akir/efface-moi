<?php

use App\Models\Organization;
use Illuminate\Support\Facades\Artisan;

it('[J4.3] rejette une ligne CSV ayant trop de colonnes sans faire planter l\'import des lignes valides suivantes', function () {
    $csv = tempnam(sys_get_temp_dir(), 'orgs-sonde-');
    file_put_contents($csv, implode("\n", [
        'name,domain,category,privacy_email,privacy_form_url,dpo_name,contact_source_url,verified_at',
        'Société, En Trop,trop-colonnes.test,directory,dpo@trop-colonnes.test,,,https://trop-colonnes.test/rgpd,2026-11-02',
        'Annuaire Valide,annuaire-valide.test,directory,dpo@annuaire-valide.test,,,https://annuaire-valide.test/rgpd,2026-11-02',
    ])."\n");

    $error = null;
    $exitCode = null;
    try {
        $exitCode = Artisan::call('organizations:import', ['file' => $csv]);
    } catch (Throwable $e) {
        $error = $e;
    } finally {
        @unlink($csv);
    }

    expect($error)->toBeNull('La commande ne doit pas lever d\'exception sur une ligne mal formée : '.($error?->getMessage() ?? ''))
        ->and($exitCode)->not->toBe(0)
        ->and(Organization::where('domain', 'annuaire-valide.test')->exists())->toBeTrue()
        ->and(Organization::where('domain', 'trop-colonnes.test')->exists())->toBeFalse();
});
