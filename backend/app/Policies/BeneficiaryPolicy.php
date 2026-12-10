<?php

namespace App\Policies;

use App\Models\Beneficiary;
use App\Models\User;

/**
 * Un agent ne voit et ne modifie QUE les dossiers des usagers qu'il suit.
 */
class BeneficiaryPolicy
{
    public function manage(User $user, Beneficiary $beneficiary): bool
    {
        return $beneficiary->user_id === $user->id;
    }
}
