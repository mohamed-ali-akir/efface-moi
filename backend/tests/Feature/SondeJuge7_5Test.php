<?php

use App\Models\Beneficiary;
use App\Models\ErasureRequest;
use App\Models\User;

it('neutralise les formules de tableur (CSV injection) dans l\'export /api/admin/dashboard/activity.csv', function () {
    config(['app.mode' => 'structure']);

    $admin = User::factory()->admin()->create(['email_verified_at' => now()]);
    $agent = User::factory()->create(['email_verified_at' => now()]);
    $beneficiary = Beneficiary::factory()->for($agent)->create();

    $orgId = $this->actingAs($agent)->postJson('/api/organizations', [
        'name' => '=SUM(1+1)',
        'domain' => 'injection-csv.test',
        'category' => 'other',
    ])->assertCreated()->json('id');

    ErasureRequest::factory()->for($agent)->manual()->create([
        'organization_id' => $orgId,
        'beneficiary_id' => $beneficiary->id,
    ]);

    $csv = $this->actingAs($admin)
        ->get('/api/admin/dashboard/activity.csv')
        ->assertOk()
        ->streamedContent();

    $lines = array_values(array_filter(preg_split('/\r?\n/', trim($csv)) ?: []));
    expect($lines)->toHaveCount(2);

    $row = str_getcsv($lines[1], ';', '"', '');
    expect($row[3] ?? '')->not->toMatch('/^[=+\-@\t\r]/');
});
