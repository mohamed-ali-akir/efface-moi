<?php

use App\Enums\FindingSource;
use App\Enums\OrganizationCategory;
use App\Enums\ProcessingBasis;
use App\Enums\RequestKind;
use App\Enums\RequestStatus;

/*
 * Les libellés des enums existent deux fois : label() côté PHP (lettres, PDF, API) et
 * frontend/src/lib/labels.ts côté React (affichage immédiat, sans attendre l'API).
 * Ce test vérifie que les deux listes restent identiques : un libellé changé d'un seul côté le fait échouer.
 *
 * DataType n'y est pas : son label() PHP est une tournure de lettre (« mon adresse postale »),
 * volontairement différente du libellé d'écran (« Adresse postale »).
 */

/**
 * Lit un objet `export const NOM: Record<...> = { cle: 'Libellé', ... }` de labels.ts.
 *
 * @return array<string, string>
 */
function frontendLabels(string $constant): array
{
    $source = str_replace("\r\n", "\n", (string) file_get_contents(base_path('../frontend/src/lib/labels.ts')));

    if (preg_match('/export const '.$constant.': Record<\w+, string> = \{\n(.*?)\n\}/s', $source, $block) !== 1) {
        throw new RuntimeException("{$constant} introuvable dans labels.ts");
    }
    preg_match_all("/^\s*(\w+): '((?:[^'\\\\]|\\\\.)*)',?$/m", $block[1], $entries, PREG_SET_ORDER);

    $labels = [];
    foreach ($entries as [, $key, $label]) {
        $labels[$key] = stripslashes($label);
    }

    return $labels;
}

it('garde les mêmes libellés dans le front et dans les enums PHP', function (string $constant, string $enum) {
    $backend = [];
    foreach ($enum::cases() as $case) {
        $backend[$case->value] = $case->label();
    }

    expect(frontendLabels($constant))->toBe($backend);
})->with([
    'statuts' => ['STATUS_LABELS', RequestStatus::class],
    'catégories' => ['CATEGORY_LABELS', OrganizationCategory::class],
    'types de demande' => ['KIND_LABELS', RequestKind::class],
    'sources du scanner' => ['FINDING_SOURCE_LABELS', FindingSource::class],
    'bases légales' => ['PROCESSING_BASIS_LABELS', ProcessingBasis::class],
]);
