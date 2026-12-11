<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

/**
 * POST /api/demo : bouton « Essayer la démo ». Connecte le visiteur au compte de démo partagé,
 * sans inscription ni mot de passe. N'existe qu'en mode démo (404 sinon).
 * Limité à 10 entrées par minute et par adresse IP (limiteur "demo-entry", AppServiceProvider).
 */
class DemoController extends Controller
{
    public function __invoke(Request $request): UserResource
    {
        abort_unless((bool) config('app.demo') && config('app.mode') !== 'structure', 404);

        $user = $this->demoUser() ?? $this->createDemoUser();

        Auth::guard('web')->login($user);
        // Nouvel identifiant de session : protège contre la fixation de session.
        $request->session()->regenerate();

        return new UserResource($user);
    }

    private function demoUser(): ?User
    {
        return User::where('email', config('app.demo_email'))->first();
    }

    /**
     * Premier visiteur après l'installation : le compte n'existe pas encore, on le crée avec ses données.
     * Deux premiers clics simultanés ne doivent ni échouer ni créer les données deux fois :
     * - un verrou fait attendre le second clic pendant que le premier crée le compte, puis le second
     *   relit le compte au lieu de le recréer (sinon il remettrait tout à zéro et changerait le mot de passe) ;
     * - en dernier recours (verrou indisponible ou expiré), la contrainte unique sur users.email refuse
     *   le second compte : on rattrape l'erreur et on prend le compte créé par l'autre clic.
     */
    private function createDemoUser(): User
    {
        return Cache::lock('demo-entry:create-account', 60)->block(30, function (): User {
            if (($user = $this->demoUser()) !== null) {
                return $user;
            }

            try {
                app(DemoSeeder::class)->setContainer(app())->__invoke();
            } catch (UniqueConstraintViolationException) {
                // Compte créé entre-temps par une requête concurrente : il suffit de le relire.
            }

            return User::where('email', config('app.demo_email'))->firstOrFail();
        });
    }
}
