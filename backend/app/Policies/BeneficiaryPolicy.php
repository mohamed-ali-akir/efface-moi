<?php

namespace App\Policies;

use App\Models\Beneficiary;
use App\Models\User;

/**
 * Cloisonnement des dossiers d'usagers (fixé par la cible, non configurable) :
 * - un agent ne voit et ne modifie QUE les dossiers des usagers qu'il suit ;
 * - un admin voit tous les dossiers de l'instance (consultation, export, mandat), sans les modifier :
 *   chaque consultation de mandat ou export reste écrite dans le journal de sécurité ;
 * - un admin gère les dossiers d'un agent anonymisé (agents:review-inactive), sinon plus personne ne pourrait
 *   révoquer le mandat ni effacer le dossier à la demande de l'usager.
 */
class BeneficiaryPolicy
{
    public function view(User $user, Beneficiary $beneficiary): bool
    {
        return $beneficiary->user_id === $user->id || $user->isAdmin();
    }

    public function manage(User $user, Beneficiary $beneficiary): bool
    {
        return $beneficiary->user_id === $user->id
            || ($user->isAdmin() && $user->isActive() && $beneficiary->user->anonymized_at !== null);
    }
}
