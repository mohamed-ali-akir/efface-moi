<?php

use App\Enums\Channel;
use App\Enums\LegalGround;
use App\Enums\ProcessingBasis;
use App\Models\ErasureRequest;
use App\Models\User;
use App\Services\LegalAdvisor;
use App\Services\LetterGenerator;
use App\Services\Letters\LetterData;
use Carbon\CarbonImmutable;

/*
 * Exactitude juridique des lettres : la base légale du traitement est déclarée par l'agent ou l'utilisateur,
 * jamais devinée ; la lettre n'affirme rien qu'il ne peut pas savoir.
 */

function draftWith(array $payload): ErasureRequest
{
    $user = User::factory()->create();
    $organization = organization();

    test()->actingAs($user)->postJson('/api/requests', [
        'url' => 'https://annuaire.exemple.test/camille',
        'organization_id' => $organization->id,
        'data_types' => ['name', 'phone'],
        'channel' => Channel::Manual->value,
        'own_data_confirmed' => true,
        ...$payload,
    ])->assertCreated();

    return ErasureRequest::query()->latest('id')->firstOrFail();
}

it('[A5.a] enregistre la base déclarée et n\'ajoute pas le retrait du consentement pour un simple compte', function () {
    $request = draftWith(['has_account' => true, 'self_published' => true]);

    expect($request->processing_basis)->toBe(ProcessingBasis::Unknown)
        ->and($request->legal_grounds->all())->not->toContain(LegalGround::ConsentWithdrawn)
        ->and($request->body)->not->toContain('je retire le consentement');
})->group('A5.a');

it('[A5.a] refuse le retrait du consentement sur une demande dont la base déclarée n\'est pas le consentement', function () {
    $request = draftWith(['processing_basis' => 'legitimate_interest']);

    $this->actingAs($request->user)
        ->patchJson("/api/requests/{$request->id}", ['legal_grounds' => ['art17_1_b']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('legal_grounds');
})->group('A5.a');

it('[A5.b] refuse l\'opposition de l\'art. 21.1 quand la base déclarée n\'est ni 6.1.e ni 6.1.f', function (string $basis) {
    $request = draftWith(['processing_basis' => $basis]);

    $this->actingAs($request->user)
        ->patchJson("/api/requests/{$request->id}", ['legal_grounds' => ['art17_1_c']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('legal_grounds');
})->with(['consent', 'contract', 'legal_obligation', 'unknown'])->group('A5.b');

it('[A5.b] accepte l\'opposition pour une base d\'intérêt légitime et l\'écrit dans la lettre', function () {
    $request = draftWith(['processing_basis' => 'legitimate_interest']);

    expect($request->legal_grounds->all())->toBe([LegalGround::Objection])
        ->and($request->body)->toContain('article 21.1');
})->group('A5.b');

it('[A5.b] écrit l\'opposition à la prospection quand elle est déclarée', function () {
    $request = draftWith(['marketing' => true]);

    expect($request->legal_grounds->all())->toContain(LegalGround::MarketingObjection)
        ->and($request->body)->toContain('21.2');
})->group('A5.b');

it('[A5.c] n\'affirme jamais l\'absence d\'autre fondement ou de motif impérieux', function (ProcessingBasis $basis, bool $marketing) {
    $grounds = app(LegalAdvisor::class)->advise(organization(), basis: $basis, marketing: $marketing)->legalGrounds;
    $letter = (new LetterGenerator)->erasure(new LetterData(
        firstName: 'Camille', lastName: 'Martin', email: 'camille@exemple.test', postalAddress: null, phone: null,
        organizationName: 'Annuaire Exemple', dpoName: null, url: 'https://annuaire.exemple.test/camille',
        dataTypes: [], legalGrounds: $grounds, date: CarbonImmutable::parse('2026-12-10'), processingBasis: $basis,
    ));

    expect($letter->body)->not->toContain('il n\'existe pas d\'autre fondement')
        ->and($letter->body)->not->toContain('il n\'existe pas de motif légitime impérieux');
})->with(function () {
    foreach (ProcessingBasis::cases() as $basis) {
        yield $basis->value => [$basis, false];
        yield $basis->value.' + prospection' => [$basis, true];
    }
})->group('A5.c');

it('[A5.c] demande à l\'organisme d\'indiquer sa base légale quand elle est inconnue, et seulement alors', function () {
    $unknown = draftWith([]);
    $declared = draftWith(['processing_basis' => 'legitimate_interest']);

    expect($unknown->body)->toContain('base légale')
        ->and($declared->body)->not->toContain('indiquer la base légale');
})->group('A5.c');

it('[A5.d] ajoute le bloc sur la vérification d\'identité (art. 12.6) quand il est demandé', function () {
    $with = draftWith(['identity_block' => true]);
    $without = draftWith([]);

    expect($with->body)->toContain('article 12.6')
        ->and($with->body)->toContain('nécessaire et proportionnée')
        ->and($without->body)->not->toContain('article 12.6');
})->group('A5.d');

it('[A5.d] propose le bloc d\'identité pour tous les droits', function (string $kind, array $extra) {
    $request = draftWith(['kind' => $kind, 'identity_block' => true, ...$extra]);

    expect($request->body)->toContain('article 12.6');
})->with([
    'accès' => ['access', []],
    'rectification' => ['rectification', ['details' => 'Mon nom est Martin, pas Martine.']],
    'limitation' => ['restriction', ['details' => 'J\'en conteste l\'exactitude.']],
])->group('A5.d');
