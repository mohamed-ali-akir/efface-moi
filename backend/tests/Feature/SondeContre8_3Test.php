<?php

use App\Models\Beneficiary;
use App\Models\Mandate;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('sonde C8.3 : l\'usager d\'un agent désactivé (pas encore anonymisé) peut faire révoquer son mandat et effacer son dossier', function () {
    Storage::fake(Mandate::DISK);
    config(['app.mode' => 'structure']);
    $admin = User::factory()->admin()->create(['last_login_at' => now()]);
    // L'agent a quitté la structure hier : l'anonymisation n'interviendra que dans 13 mois.
    $left = User::factory()->create(['last_login_at' => now()->subDay(), 'deactivated_at' => now()]);
    $beneficiary = Beneficiary::factory()->for($left)->create();
    $mandate = Mandate::store($beneficiary, UploadedFile::fake()->createWithContent('m.pdf', "%PDF-1.4\n%%EOF\n"),
        now()->subDays(10)->toDateString(), now()->addYear()->toDateString());

    $revoke = $this->actingAs($admin)->postJson("/api/beneficiaries/{$beneficiary->id}/mandates/{$mandate->id}/revoke");
    $delete = $this->actingAs($admin)->deleteJson("/api/beneficiaries/{$beneficiary->id}");

    expect([$revoke->status(), $delete->status()])->toBe([200, 204],
        'révocation '.$revoke->status().', effacement '.$delete->status().' : personne ne peut agir avant l\'anonymisation de l\'agent');
});
