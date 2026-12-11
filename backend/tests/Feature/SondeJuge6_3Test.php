<?php

use App\Exceptions\InvalidConfigurationException;
use App\Support\ConfigValidator;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Mail;

it('interdit APP_DEMO=true sur une instance en mode structure (démarrage, structure:check et /api/demo)', function () {
    config([
        'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)),
        'app.url' => 'https://efface-moi.asso-exemple.test',
        'app.debug' => false,
        'app.mode' => 'structure',
        'app.demo' => true,
        'structure.name' => 'Asso Exemple',
        'structure.address' => '3 rue des Lilas, 71100 Chalon-sur-Saône',
        'structure.contact_email' => 'contact@asso-exemple.test',
        'structure.dpo_email' => 'dpo@asso-exemple.test',
        'services.mail_sender' => 'smtp',
        'mail.default' => 'smtp',
        'mail.mailers.smtp.host' => 'smtp.asso-exemple.test',
        'mail.from.address' => 'envoi@asso-exemple.test',
    ]);

    expect(ConfigValidator::problems())->not->toBe([])
        ->and(fn () => ConfigValidator::guardBoot(production: true, console: false))
        ->toThrow(InvalidConfigurationException::class);

    $transport = new ArrayTransport;
    Mail::mailer('smtp')->setSymfonyTransport($transport);

    $this->artisan('structure:check')->assertFailed();
    expect($transport->messages())->toHaveCount(0);

    expect(fromSpa()->postJson('/api/demo')->status())->toBeIn([403, 404]);
});
