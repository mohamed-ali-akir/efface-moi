<?php

namespace App\Http\Resources;

use App\Models\Mandate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Mandate
 */
class MandateResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'original_name' => $this->original_name,
            'signed_on' => $this->signed_on->toDateString(),
            'expires_on' => $this->expires_on->toDateString(),
            'revoked_at' => $this->revoked_at?->toIso8601String(),
            'state' => $this->state(),
        ];
    }
}
