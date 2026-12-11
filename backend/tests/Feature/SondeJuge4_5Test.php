<?php

use App\Enums\Channel;
use App\Models\Beneficiary;
use App\Models\Mandate;
use App\Models\Organization;
use App\Models\User;
use App\Services\Mail\MailSender;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mime\Email;

it('[J4.5] n\'expose pas l\'adresse e-mail personnelle de l\'agent dans la lettre envoyée par le SMTP de la structure', function () {
    config([
        'app.mode' => 'structure',
        'services.mail_sender' => 'smtp',
        'mail.default' => 'array',
        'mail.from.address' => 'contact@asso-exemple.test',
        'mail.from.name' => 'Asso Exemple',
        'team.structure_name' => 'Asso Exemple',
        'services.smtp_sender.reply_to' => 'reponses@asso-exemple.test',
        'services.smtp_sender.copy_agent' => false,
    ]);
    app()->forgetInstance(MailSender::class);
    Storage::fake('local');

    $agent = User::factory()->create([
        'email' => 'benevole.prive@asso-exemple.test',
        'email_verified_at' => now(),
    ]);
    $beneficiary = Beneficiary::factory()->for($agent)->create([
        'first_name' => 'Nadia',
        'last_name' => 'Benali',
        'email' => 'nadia@exemple.test',
    ]);
    Mandate::store(
        $beneficiary,
        UploadedFile::fake()->createWithContent('mandat.pdf', "%PDF-1.4\n%%EOF\n"),
        now()->subDays(5)->toDateString(),
        now()->addYear()->toDateString(),
    );
    $organization = Organization::factory()->create([
        'domain' => 'annuaire-cible.test',
        'privacy_email' => 'dpo@annuaire-cible.test',
        'verified_at' => now(),
    ]);

    $id = $this->actingAs($agent)->postJson('/api/requests', [
        'url' => 'https://annuaire-cible.test/nadia',
        'organization_id' => $organization->id,
        'data_types' => ['name'],
        'channel' => Channel::Gmail->value,
        'beneficiary_id' => $beneficiary->id,
    ])->assertCreated()->json('id');

    $this->actingAs($agent)->postJson("/api/requests/{$id}/send")->assertAccepted();

    /** @var ArrayTransport $transport */
    $transport = Mail::mailer('array')->getSymfonyTransport();
    $sent = $transport->messages()->last()?->getOriginalMessage();

    expect($sent)->toBeInstanceOf(Email::class);

    /** @var Email $sent */
    expect((string) $sent->getTextBody())
        ->not->toContain('benevole.prive@asso-exemple.test')
        ->and($sent->getCc())->toBe([]);
});
