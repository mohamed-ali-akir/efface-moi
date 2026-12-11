<?php

use App\Enums\Channel;
use App\Models\Beneficiary;
use App\Models\ErasureRequest;
use App\Models\Mandate;
use App\Models\User;
use App\Notifications\DeadlinePassed;
use App\Notifications\ReceptionDateMissing;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

it('n\'envoie plus de notifications de suivi (délai dépassé, rappel de réception) à un agent désactivé', function () {
    config(['app.mode' => 'structure']);
    Storage::fake('local');
    Notification::fake();
    Carbon::setTestNow('2026-10-01 09:00:00');

    $admin = User::factory()->admin()->create(['email_verified_at' => now()]);
    $agent = User::factory()->create(['email_verified_at' => now()]);
    $beneficiary = Beneficiary::factory()->for($agent)->create();
    Mandate::store(
        $beneficiary,
        UploadedFile::fake()->createWithContent('mandat.pdf', "%PDF-1.4\n%%EOF\n"),
        '2026-09-01',
        '2027-09-01',
    );

    $emailReq = ErasureRequest::factory()->for($agent)->create([
        'channel' => Channel::Manual,
        'beneficiary_id' => $beneficiary->id,
    ]);
    $this->actingAs($agent)
        ->postJson("/api/requests/{$emailReq->id}/mark-sent", [
            'send_method' => 'email',
            'sent_at' => '2026-10-01 09:00:00',
        ])
        ->assertOk();

    $postReq = ErasureRequest::factory()->for($agent)->create([
        'channel' => Channel::Manual,
        'beneficiary_id' => $beneficiary->id,
    ]);
    $this->actingAs($agent)
        ->postJson("/api/requests/{$postReq->id}/mark-sent", [
            'send_method' => 'post',
            'sent_at' => '2026-10-01 09:00:00',
        ])
        ->assertOk();

    $this->actingAs($admin)
        ->postJson("/api/admin/users/{$agent->id}/deactivate")
        ->assertOk();

    Carbon::setTestNow('2026-11-15 08:00:00');
    $this->artisan('requests:check-deadlines')->assertSuccessful();

    Notification::assertNotSentTo($agent, DeadlinePassed::class);
    Notification::assertNotSentTo($agent, ReceptionDateMissing::class);
});
