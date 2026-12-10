<?php

namespace App\Actions;

use App\Enums\Channel;
use App\Enums\DataType;
use App\Enums\ProcessingBasis;
use App\Enums\RequestKind;
use App\Models\Beneficiary;

/**
 * Données nécessaires pour créer un brouillon, quelle que soit leur origine
 * (assistant de création ou résultat du scanner).
 */
final readonly class DraftInput
{
    /**
     * @param  list<DataType>  $dataTypes
     * @param  array<string, mixed>  $context  informations conservées dans l'événement "created"
     */
    public function __construct(
        public string $url,
        public RequestKind $kind = RequestKind::Erasure,
        public array $dataTypes = [],
        public ?string $details = null,
        public bool $selfPublished = false,
        public bool $hasAccount = false,
        public ?Channel $channel = null,
        // Base légale déclarée (jamais déduite de selfPublished ou hasAccount, qui restent dans l'historique).
        public ProcessingBasis $processingBasis = ProcessingBasis::Unknown,
        public bool $marketing = false,
        public bool $identityBlock = false,
        public array $context = [],
        // Mode structure : usager au nom duquel la lettre est écrite.
        public ?Beneficiary $beneficiary = null,
    ) {}
}
