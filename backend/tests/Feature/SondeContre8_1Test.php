<?php

use App\Enums\RequestStatus;
use App\Models\Beneficiary;
use App\Models\ErasureRequest;
use App\Models\Mandate;
use App\Models\User;
use App\Services\Mail\FakeSender;
use App\Services\Mail\MailSender;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('sonde C8.1 : la relance d\'un admin sur la demande d\'un agent anonymisé part, ou est refusée, jamais acceptée en silence', function () {
    Storage::fake('local');
    config(['app.mode' => 'structure', 'services.mail_sender' => 'smtp']);
    app()->instance(MailSender::class, $fake = new FakeSender);

    $admin = User::factory()->admin()->create(['last_login_at' => now()]);
    $gone = User::factory()->create(['anonymized_at' => now(), 'deactivated_at' => now()]);
    $beneficiary = Beneficiary::factory()->for($gone)->create();
    Mandate::store($beneficiary, UploadedFile::fake()->createWithContent('m.pdf', "%PDF-1.4\n%%EOF\n"),
        now()->subDays(10)->toDateString(), now()->addYear()->toDateString());
    $overdue = ErasureRequest::factory()->for($gone)->status(RequestStatus::Overdue, '-40 days', '-5 days')
        ->create(['beneficiary_id' => $beneficiary->id]);

    $response = $this->actingAs($admin)->postJson("/api/requests/{$overdue->id}/reminder");

    $traced = $overdue->events()->whereIn('type', ['reminder_sent', 'send_failed'])->exists();
    expect($response->status() >= 400 || $traced)
        ->toBeTrue('relance acceptée ('.$response->status().') mais ni envoyée ('.count($fake->sent).' message) ni tracée dans l\'historique');
});
