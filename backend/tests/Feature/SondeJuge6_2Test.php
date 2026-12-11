<?php

use App\Exceptions\InvalidConfigurationException;
use App\Support\ConfigValidator;

it('refuse au démarrage en production une valeur APP_MODE invalide ou vide', function () {
    config([
        'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)),
        'app.url' => 'https://efface-moi.asso-exemple.test',
        'app.debug' => false,
        'services.mail_sender' => 'fake',
        'mail.default' => 'log',
        'structure.name' => null,
        'structure.address' => null,
        'structure.contact_email' => null,
        'structure.dpo_email' => null,
    ]);

    foreach (['struture', '', 'production'] as $badMode) {
        config(['app.mode' => $badMode]);

        expect(ConfigValidator::problems())
            ->not->toBe([], "APP_MODE=« {$badMode} » doit être refusé par ConfigValidator.")
            ->and(fn () => ConfigValidator::guardBoot(production: true, console: false))
            ->toThrow(InvalidConfigurationException::class);
    }
});
