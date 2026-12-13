<?php

namespace App\Policies;

use App\Models\ErasureRequest;
use App\Models\User;

/**
 * Un utilisateur ne voit et ne modifie QUE ses propres demandes.
 * Exception : un admin actif reprend les demandes d'un agent anonymisé (agents:review-inactive), comme ses dossiers
 * d'usagers (BeneficiaryPolicy::manage) ; sinon plus personne ne pourrait les suivre, les clore ni les effacer.
 * Laravel trouve cette classe tout seul grâce à la convention de nommage
 * (App\Models\ErasureRequest → App\Policies\ErasureRequestPolicy).
 */
class ErasureRequestPolicy
{
    public function view(User $user, ErasureRequest $request): bool
    {
        return $this->owns($user, $request);
    }

    public function update(User $user, ErasureRequest $request): bool
    {
        return $this->owns($user, $request);
    }

    public function delete(User $user, ErasureRequest $request): bool
    {
        return $this->owns($user, $request);
    }

    private function owns(User $user, ErasureRequest $request): bool
    {
        return $request->user_id === $user->id
            || ($user->isAdmin() && $user->isActive() && $request->user->anonymized_at !== null);
    }
}
