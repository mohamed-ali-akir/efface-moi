<?php

use App\Actions\DraftInput;
use App\Enums\Channel;
use App\Enums\LegalGround;
use App\Enums\OrganizationCategory;
use App\Enums\ProcessingBasis;
use App\Models\Organization;
use App\Services\LegalAdvisor;

/**
 * Organisme construit en mémoire (pas enregistré) : le test n'a pas besoin de base de données.
 */
function org(OrganizationCategory $category, ?string $email = 'dpo@exemple.test', bool $verified = true): Organization
{
    $organization = new Organization(['name' => 'Exemple', 'domain' => 'exemple.test', 'category' => $category, 'privacy_email' => $email]);
    $organization->verified_at = $verified ? now() : null;

    return $organization;
}

function warningCodes(Organization $organization): array
{
    return array_column((new LegalAdvisor)->warnings($organization), 'code');
}

it('suggère par défaut le seul motif « plus nécessaires » quand la base légale est inconnue', function () {
    $advice = (new LegalAdvisor)->advise(org(OrganizationCategory::Directory));

    expect($advice->legalGrounds)->toBe([LegalGround::NoLongerNecessary])
        ->and($advice->warnings)->toBe([])
        ->and($advice->suggestedChannel)->toBe(Channel::Gmail);
});

it('[A5.a] ne propose le retrait du consentement que si le consentement est la base déclarée', function (ProcessingBasis $basis, bool $expected) {
    $advice = (new LegalAdvisor)->advise(org(OrganizationCategory::Forum), basis: $basis);

    expect(in_array(LegalGround::ConsentWithdrawn, $advice->legalGrounds, true))->toBe($expected);
})->with([
    'consentement' => [ProcessingBasis::Consent, true],
    'contrat (un compte sur le site)' => [ProcessingBasis::Contract, false],
    'intérêt légitime' => [ProcessingBasis::LegitimateInterest, false],
    'inconnue' => [ProcessingBasis::Unknown, false],
])->group('A5.a');

it('[A5.a] ne déduit plus le consentement d\'un compte ou d\'une publication par l\'utilisateur', function () {
    $input = new DraftInput(url: 'https://forum.exemple.test/u/1', selfPublished: true, hasAccount: true);

    $advice = (new LegalAdvisor)->advise(org(OrganizationCategory::Forum), basis: $input->processingBasis);

    expect($input->processingBasis)->toBe(ProcessingBasis::Unknown)
        ->and($advice->legalGrounds)->not->toContain(LegalGround::ConsentWithdrawn);
})->group('A5.a');

it('[A5.b] ne met l\'opposition de l\'art. 21.1 que pour une base 6.1.e ou 6.1.f déclarée', function (ProcessingBasis $basis, bool $expected) {
    $advice = (new LegalAdvisor)->advise(org(OrganizationCategory::Directory), basis: $basis);

    expect(in_array(LegalGround::Objection, $advice->legalGrounds, true))->toBe($expected);
})->with([
    'intérêt légitime (6.1.f)' => [ProcessingBasis::LegitimateInterest, true],
    'mission d\'intérêt public (6.1.e)' => [ProcessingBasis::PublicInterest, true],
    'consentement' => [ProcessingBasis::Consent, false],
    'contrat' => [ProcessingBasis::Contract, false],
    'obligation légale' => [ProcessingBasis::LegalObligation, false],
    'inconnue' => [ProcessingBasis::Unknown, false],
])->group('A5.b');

it('[A5.b] met l\'opposition à la prospection (art. 21.2) quelle que soit la base', function (ProcessingBasis $basis) {
    $advice = (new LegalAdvisor)->advise(org(OrganizationCategory::Directory), basis: $basis, marketing: true);

    expect($advice->legalGrounds)->toContain(LegalGround::MarketingObjection);
})->with([ProcessingBasis::Unknown, ProcessingBasis::Consent, ProcessingBasis::Contract])->group('A5.b');

it('[A5.b] propose toujours au moins un motif d\'effacement', function (ProcessingBasis $basis) {
    expect((new LegalAdvisor)->advise(org(OrganizationCategory::Directory), basis: $basis)->legalGrounds)->not->toBe([]);
})->with(ProcessingBasis::cases())->group('A5.b');

it('avertit d\'un refus probable pour un registre légal', function () {
    expect(warningCodes(org(OrganizationCategory::LegalRegistry)))->toBe(['legal_publication']);
});

it('avertit sur la liberté d\'expression pour la presse', function () {
    expect(warningCodes(org(OrganizationCategory::Press)))->toBe(['freedom_of_expression']);
});

it('impose le canal manuel pour un moteur de recherche', function () {
    $advice = (new LegalAdvisor)->advise(org(OrganizationCategory::SearchEngine));

    expect($advice->suggestedChannel)->toBe(Channel::Manual)
        ->and(array_column($advice->warnings, 'code'))->toBe(['dereferencing_form']);
});

it('suggère le canal manuel quand l\'organisme n\'a pas d\'e-mail', function () {
    expect((new LegalAdvisor)->suggestedChannel(org(OrganizationCategory::Directory, email: null)))->toBe(Channel::Manual);
});

it('signale des coordonnées non vérifiées', function () {
    expect(warningCodes(org(OrganizationCategory::Directory, verified: false)))->toBe(['unverified_contact']);
});
