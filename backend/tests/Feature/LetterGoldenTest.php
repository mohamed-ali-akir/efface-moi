<?php

use App\Console\Commands\LettersGoldenCommand;
use App\Enums\RequestKind;
use App\Services\LetterGenerator;
use App\Services\Letters\Letter;

/*
 * Banc de lettres rejouable : chaque lettre produite est comparée, au caractère près, à son fichier de référence.
 */

it('[B4.a] le banc couvre chaque type de droit, chaque canal, avec et sans mandat, et au moins 20 lettres', function () {
    $names = array_keys(LettersGoldenCommand::cases());
    $files = array_map(fn ($f) => basename($f, '.txt'), glob(LettersGoldenCommand::directory().'/*.txt'));
    sort($files);

    expect(count($names))->toBeGreaterThanOrEqual(20)
        ->and($files)->toBe($names);
    foreach (RequestKind::cases() as $kind) {
        foreach (['email', 'courrier'] as $canal) {
            foreach (['sans-mandat', 'mandat'] as $mandat) {
                expect($names)->toContain("{$kind->value}-{$canal}-{$mandat}");
            }
        }
    }
    expect(collect($names)->filter(fn ($n) => str_starts_with($n, 'erasure-fondement-'))->count())->toBeGreaterThanOrEqual(7)
        ->and(collect($names)->filter(fn ($n) => str_starts_with($n, 'relance-'))->count())->toBeGreaterThanOrEqual(2);
})->group('B4.a');

it('[B4.b] chaque lettre générée est identique, au caractère près, à son fichier de référence', function (string $name) {
    $make = LettersGoldenCommand::cases()[$name];
    $expected = str_replace("\r\n", "\n", (string) file_get_contents(LettersGoldenCommand::directory()."/{$name}.txt"));

    expect(LettersGoldenCommand::render($make(app(LetterGenerator::class))))->toBe($expected);
})->with(fn () => array_keys(LettersGoldenCommand::cases()))->group('B4.b');

it('[B4.b] le banc voit un changement de modèle : une lettre modifiée diffère de sa référence', function () {
    $make = LettersGoldenCommand::cases()['erasure-email-sans-mandat'];
    $letter = $make(app(LetterGenerator::class));
    $altered = new Letter($letter->subject, str_replace('Madame, Monsieur', 'Madame', $letter->body));
    $expected = str_replace("\r\n", "\n", (string) file_get_contents(LettersGoldenCommand::directory().'/erasure-email-sans-mandat.txt'));

    expect($letter->body)->toContain('Madame, Monsieur')
        ->and(LettersGoldenCommand::render($altered))->not->toBe($expected);
})->group('B4.b');
