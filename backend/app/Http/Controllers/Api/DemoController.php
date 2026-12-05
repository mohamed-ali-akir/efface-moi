<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * POST /api/demo : bouton « Essayer la démo ». Connecte le visiteur au compte de démo partagé,
 * sans inscription ni mot de passe. N'existe qu'en mode démo (404 sinon).
 * Limité à 10 entrées par minute et par adresse IP (limiteur "demo-entry", AppServiceProvider).
 */
class DemoController extends Controller
{
    public function __invoke(Request $request): UserResource
    {
        abort_unless((bool) config('app.demo'), 404);

        $user = User::where('email', config('app.demo_email'))->first();
        if ($user === null) {
            // Premier visiteur après l'installation : le compte n'existe pas encore.
            app(DemoSeeder::class)->setContainer(app())->__invoke();
            $user = User::where('email', config('app.demo_email'))->firstOrFail();
        }

        Auth::guard('web')->login($user);
        // Nouvel identifiant de session : protège contre la fixation de session.
        $request->session()->regenerate();

        return new UserResource($user);
    }
}
