<?php

namespace App\Http\Resources;

use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Organization */
class OrganizationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        // Coordonnées saisies par un autre utilisateur et jamais vérifiées : masquées (voir contactsTrustedBy).
        $trusted = $this->contactsTrustedBy($request->user());

        return [
            'id' => $this->id,
            'name' => $this->name,
            'domain' => $this->domain,
            'category' => $this->category,
            'category_label' => $this->category->label(),
            'privacy_email' => $trusted ? $this->privacy_email : null,
            'privacy_form_url' => $trusted ? $this->privacy_form_url : null,
            'dpo_name' => $trusted ? $this->dpo_name : null,
            'contacts_hidden' => ! $trusted,
            'verified' => $this->isVerified(),
            'verified_at' => $this->verified_at?->toIso8601String(),
            'contact_source_url' => $trusted ? $this->contact_source_url : null,
            // Vérifié il y a plus de 12 mois (réglable) : le contact a pu changer.
            'needs_reverification' => $this->needsReverification(),
            // Ajouté par un utilisateur (et non par le seeder) : contacts à prendre avec prudence.
            'user_created' => $this->user_created,
            // false : adresse saisie par un autre utilisateur et non vérifiée, l'envoi Gmail est refusé
            // (voir Organization::acceptsGmailFrom). Le front propose alors seulement l'envoi manuel.
            'gmail_allowed' => $request->user() !== null && $this->acceptsGmailFrom($request->user()),
        ];
    }
}
