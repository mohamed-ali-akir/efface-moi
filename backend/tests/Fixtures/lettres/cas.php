<?php

/*
 * Banc de lettres de référence : un cas par combinaison type de droit × fondements × canal × mandat.
 * Chaque cas donne une lettre ; son texte exact est rangé dans <nom>.txt, à côté de ce fichier.
 *
 * Régénérer après une modification VOULUE d'un modèle, puis relire le diff avant de commiter :
 *   php artisan letters:golden
 * La CI régénère et échoue si un fichier change sans avoir été commité.
 */

use App\Enums\DataType;
use App\Enums\LegalGround;
use App\Enums\ProcessingBasis;
use App\Enums\RequestKind;
use App\Services\LetterGenerator;
use App\Services\Letters\Letter;
use App\Services\Letters\LetterData;
use App\Services\Letters\MandateInfo;
use Carbon\CarbonImmutable;

$data = function (array $overrides = []): LetterData {
    return new LetterData(...array_merge([
        'firstName' => 'Camille',
        'lastName' => 'Martin',
        'email' => 'camille.martin@exemple.test',
        'postalAddress' => null,
        'phone' => null,
        'organizationName' => 'Annuaire Exemple',
        'dpoName' => null,
        'url' => 'https://annuaire.exemple.test/camille-martin',
        'dataTypes' => [DataType::Name, DataType::PostalAddress, DataType::Phone],
        'legalGrounds' => [LegalGround::Objection],
        'date' => CarbonImmutable::parse('2026-10-10'),
        'processingBasis' => ProcessingBasis::LegitimateInterest,
    ], $overrides));
};

// Canal : par e-mail, l'adresse suffit ; par courrier, la lettre porte l'adresse postale et le téléphone.
$canaux = [
    'email' => [],
    'courrier' => ['postalAddress' => '12 rue des Lilas, 71100 Chalon-sur-Saône', 'phone' => '06 00 00 00 00'],
];
// Mandat : l'agent d'une structure agit pour l'usager.
$mandats = [
    'sans-mandat' => [],
    'mandat' => ['mandate' => new MandateInfo('Sacha Durand', CarbonImmutable::parse('2026-09-01'), CarbonImmutable::parse('2027-09-01'), 'Maison France Services de Chalon')],
];
$details = [
    'erasure' => null,
    'access' => null,
    'rectification' => 'Mon nom est mal orthographié : il faut lire « Martin » et non « Martain ».',
    'restriction' => 'J\'ai contesté l\'exactitude de ces données le 1er octobre 2026.',
];

$cas = [];

// 1. Chaque type de droit × canal × mandat (16 lettres).
foreach (RequestKind::cases() as $kind) {
    foreach ($canaux as $canal => $c) {
        foreach ($mandats as $mandat => $m) {
            $d = $data([...$c, ...$m, 'kind' => $kind, 'details' => $details[$kind->value]]);
            $cas["{$kind->value}-{$canal}-{$mandat}"] = fn (LetterGenerator $g): Letter => $g->initial($d);
        }
    }
}

// 2. Effacement : chaque fondement, avec la base légale qu'il suppose.
$fondements = [
    'plus-necessaire' => [[LegalGround::NoLongerNecessary], ProcessingBasis::Contract],
    'retrait-consentement' => [[LegalGround::ConsentWithdrawn], ProcessingBasis::Consent],
    'opposition-interet-public' => [[LegalGround::Objection], ProcessingBasis::PublicInterest],
    'opposition-prospection' => [[LegalGround::MarketingObjection], ProcessingBasis::Unknown],
    'traitement-illicite' => [[LegalGround::UnlawfulProcessing], ProcessingBasis::Unknown],
    'obligation-legale' => [[LegalGround::LegalObligation], ProcessingBasis::LegalObligation],
    'donnees-enfant' => [[LegalGround::ChildData], ProcessingBasis::Consent],
    'plusieurs-fondements' => [[LegalGround::Objection, LegalGround::NoLongerNecessary, LegalGround::UnlawfulProcessing], ProcessingBasis::LegitimateInterest],
];
foreach ($fondements as $nom => [$grounds, $basis]) {
    $d = $data(['legalGrounds' => $grounds, 'processingBasis' => $basis]);
    $cas["erasure-fondement-{$nom}"] = fn (LetterGenerator $g): Letter => $g->initial($d);
}

// 3. Variantes : DPO nommé, demande de pièce d'identité (art. 12.6).
$d = $data(['dpoName' => 'Dominique Leroy']);
$cas['erasure-dpo'] = fn (LetterGenerator $g): Letter => $g->initial($d);
$d = $data(['identityBlock' => true]);
$cas['erasure-piece-identite'] = fn (LetterGenerator $g): Letter => $g->initial($d);
$d = $data(['identityBlock' => true] + $mandats['mandat']);
$cas['erasure-piece-identite-mandat'] = fn (LetterGenerator $g): Letter => $g->initial($d);

// 4. Relances, sans et avec mandat.
foreach ($mandats as $mandat => $m) {
    foreach ([RequestKind::Erasure, RequestKind::Access] as $kind) {
        $d = $data([...$m, 'kind' => $kind]);
        $cas["relance-{$kind->value}-{$mandat}"] = fn (LetterGenerator $g): Letter => $g->reminder(
            $d, CarbonImmutable::parse('2026-10-10'), CarbonImmutable::parse('2026-11-10'),
        );
    }
}

ksort($cas);

return $cas;
