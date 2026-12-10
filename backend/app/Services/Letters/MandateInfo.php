<?php

namespace App\Services\Letters;

use App\Models\Mandate;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Ce que la lettre dit du mandat : qui agit (l'agent), depuis quand et jusqu'à quand.
 */
final readonly class MandateInfo
{
    public function __construct(
        public string $agentName,
        public CarbonImmutable $signedOn,
        public CarbonImmutable $expiresOn,
        public ?string $structureName = null,
    ) {}

    public static function from(User $agent, Mandate $mandate): self
    {
        $structure = config('team.structure_name');

        return new self(
            agentName: $agent->profile?->fullName() ?? $agent->name,
            signedOn: $mandate->signed_on,
            expiresOn: $mandate->expires_on,
            structureName: is_string($structure) && $structure !== '' ? $structure : null,
        );
    }
}
