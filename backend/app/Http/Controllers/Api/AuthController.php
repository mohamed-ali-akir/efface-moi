<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Notifications\RegistrationAttempted;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Authentification Sanctum en mode SPA : ce sont des sessions Laravel classiques
 * (cookie de session + cookie XSRF-TOKEN), pas des jetons d'API.
 */
class AuthController extends Controller
{
    /**
     * Même réponse (202, sans session) que l'adresse soit libre ou déjà prise : l'inscription ne permet pas de savoir
     * qui a un compte (OWASP-F4). Adresse libre : compte créé et lien de vérification envoyé. Adresse prise : rien
     * n'est créé ni modifié, le titulaire est prévenu par e-mail. On se connecte ensuite avec son mot de passe.
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $data = $request->validated();
        $accepted = response()->json([
            'message' => 'Si cette adresse n\'a pas encore de compte, il vient d\'être créé : ouvrez le lien reçu par e-mail pour le confirmer, puis connectez-vous.',
        ], 202);

        $existing = User::where('email', $data['email'])->first();
        if ($existing !== null) {
            // Même coût qu'une création (hachage du mot de passe) : le temps de réponse ne trahit rien non plus.
            Hash::make($data['password']);
            $existing->notify(new RegistrationAttempted);

            return $accepted;
        }

        // Transaction : soit l'utilisateur ET son profil sont créés, soit aucun des deux.
        $user = DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['first_name'].' '.$data['last_name'],
                'email' => $data['email'],
                'password' => $data['password'], // haché automatiquement par le cast "hashed"
            ]);
            $user->profile()->create([
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
            ]);

            return $user;
        });

        // L'événement Registered déclenche l'envoi du lien de vérification (MustVerifyEmail).
        event(new Registered($user));

        return $accepted;
    }

    public function login(LoginRequest $request): UserResource
    {
        // Compte désactivé : même message qu'un mauvais mot de passe (pas d'indice sur l'existence du compte).
        if (! Auth::attempt([...$request->validated(), fn ($query) => $query->whereNull('deactivated_at')])) {
            throw ValidationException::withMessages([
                'email' => 'Identifiants incorrects.',
            ]);
        }

        // Nouvel identifiant de session après connexion : protège contre la fixation de session.
        $request->session()->regenerate();

        // Compte utilisé : il sort de la liste des comptes inactifs signalés (config retention).
        $request->user()?->forceFill(['last_login_at' => now(), 'inactivity_notified_at' => null])->save();

        return new UserResource($request->user());
    }

    public function logout(Request $request): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    public function user(Request $request): UserResource
    {
        return new UserResource($request->user());
    }
}
