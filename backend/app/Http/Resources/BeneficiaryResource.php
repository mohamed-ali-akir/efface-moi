<?php

namespace App\Http\Resources;

use App\Models\Beneficiary;
use App\Models\Mandate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Beneficiary
 */
class BeneficiaryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'email' => $this->email,
            'postal_address' => $this->postal_address,
            'phone' => $this->phone,
            'has_valid_mandate' => $this->mandates->contains(fn (Mandate $mandate) => $mandate->isValid()),
            // L'agent qui suit l'usager (ou un admin pour le dossier d'un agent anonymisé) : boutons de modification.
            'can_manage' => $request->user()?->can('manage', $this->resource) === true,
            'mandates' => MandateResource::collection($this->mandates),
        ];
    }
}
