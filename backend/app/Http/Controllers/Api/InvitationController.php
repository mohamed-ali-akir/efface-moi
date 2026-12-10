<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;

/**
 * Côté invité : lecture et acceptation d'un lien d'invitation (usage unique, expirant).
 * Jeton inconnu ou déjà utilisé : 404 ; expiré : 410.
 */
class InvitationController extends Controller
{
    public function show(string $token): JsonResponse
    {
        $invitation = $this->usable($token);

        return response()->json([
            'email' => $invitation->email,
            'role' => $invitation->role,
            'expires_at' => $invitation->expires_at->toIso8601String(),
        ]);
    }

    public function accept(Request $request, string $token): JsonResponse
    {
        // Lien vérifié avant le formulaire : un lien mort répond 404 ou 410, pas une erreur de mot de passe.
        $this->usable($token);

        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $user = DB::transaction(function () use ($token, $data) {
            // Verrou : deux acceptations simultanées du même lien ne créent qu'un compte.
            $invitation = Invitation::where('token_hash', hash('sha256', $token))->lockForUpdate()->first();
            abort_if($invitation === null || $invitation->accepted_at !== null, 404, 'Invitation introuvable ou déjà utilisée.');
            abort_if($invitation->isExpired(), 410, 'Cette invitation a expiré. Demandez-en une nouvelle à un administrateur.');
            abort_if(User::where('email', $invitation->email)->exists(), 409, 'Un compte existe déjà pour cette adresse.');

            $user = User::create([
                'name' => $data['first_name'].' '.$data['last_name'],
                'email' => $invitation->email,
                'password' => $data['password'],
            ]);
            // Le lien reçu par e-mail prouve l'adresse ; le rôle vient de l'invitation, jamais de la requête.
            $user->forceFill(['role' => $invitation->role, 'email_verified_at' => now()])->save();
            $user->profile()->create(['first_name' => $data['first_name'], 'last_name' => $data['last_name']]);
            $invitation->forceFill(['accepted_at' => now()])->save();

            return $user;
        });

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return (new UserResource($user))->response()->setStatusCode(201);
    }

    private function usable(string $token): Invitation
    {
        $invitation = Invitation::pendingFor($token) ?? abort(404, 'Invitation introuvable ou déjà utilisée.');
        abort_if($invitation->isExpired(), 410, 'Cette invitation a expiré. Demandez-en une nouvelle à un administrateur.');

        return $invitation;
    }
}
