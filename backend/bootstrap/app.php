<?php

use App\Exceptions\InvalidTransitionException;
use App\Http\Controllers\HealthController;
use App\Http\Middleware\BlockInDemo;
use App\Http\Middleware\EnsureStructureMode;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\LogSecurityResponses;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        // Contrôle de santé : hors des groupes « web » et « api » (pas de session, donc lisible base en panne).
        // 503 si la base, le planificateur ou un worker ne répond plus (HealthCheck).
        then: function () {
            Route::get('/up', HealthController::class)->name('health');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Mode SPA de Sanctum : les requêtes venant du front (domaines "stateful")
        // passent par la session + la vérification CSRF, comme une app web classique.
        $middleware->statefulApi();

        // Journal de sécurité : chaque refus 403 et chaque blocage 429, sur l'API comme sur les routes web.
        $middleware->prependToGroup('api', LogSecurityResponses::class);
        $middleware->prependToGroup('web', LogSecurityResponses::class);

        /*
         * Proxys de confiance, pilotés par TRUSTED_PROXIES (adresses ou plages CIDR séparées par des virgules).
         * Derrière un proxy (celui d'alwaysdata par exemple), toutes les requêtes arrivent de son adresse :
         * sans cette liste, les limiteurs "demo-entry" et "guest-forms" compteraient tous les visiteurs
         * comme une seule IP. Avec elle, Laravel lit l'IP réelle dans X-Forwarded-For, mais seulement
         * si la requête vient d'un de ces proxys : un visiteur direct ne peut pas inventer son IP.
         * Vide par défaut : aucun proxy de confiance, l'en-tête est ignoré.
         *
         * La liste vient de config('trustedproxy.proxies') (config/trustedproxy.php), que le middleware lit
         * à chaque requête : ce fichier s'exécute avant le chargement du .env, un env() ici ne la verrait pas.
         * "at" vide : rien d'imposé ici, et le réglage statique est remis à zéro à chaque démarrage.
         * En-têtes limités à l'IP, au protocole et au port : l'hôte vient d'APP_URL, jamais du proxy.
         */
        $middleware->trustProxies(
            at: [],
            headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_PORT,
        );

        // Visiteur non connecté sur une route "auth" de web.php : on le renvoie vers la page React.
        $middleware->redirectGuestsTo('/login');

        // Routes désactivées en mode démo (inscription, Gmail, suppression du compte de démo…).
        $middleware->alias([
            'not-in-demo' => BlockInDemo::class,
            // Compte désactivé : session fermée et 403 (mode structure).
            'active' => EnsureUserIsActive::class,
            'role' => EnsureUserHasRole::class,
            'structure' => EnsureStructureMode::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Liens ouverts par le navigateur (<a href>) vers une route "auth" de web.php : connexion Gmail,
        // PDF de plainte, export. Session expirée : la règle ci-dessus (api/*) rendait un JSON 401 brut ;
        // on renvoie vers la page de connexion. Les appels axios (Accept: JSON) gardent leur 401.
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            $middleware = $request->route()?->gatherMiddleware() ?? [];

            return ! $request->expectsJson() && in_array('web', $middleware, true)
                ? redirect()->guest('/login')
                : null;
        });

        // Une transition de statut interdite est une erreur de l'utilisateur (409), pas un bug serveur (500).
        $exceptions->render(fn (InvalidTransitionException $e) => response()->json([
            'message' => $e->getMessage(),
        ], 409));

        // Message du limiteur de requêtes (throttle) en français.
        $exceptions->render(fn (ThrottleRequestsException $e) => response()->json([
            'message' => 'Trop de tentatives. Réessayez dans quelques minutes.',
        ], 429, $e->getHeaders()));
    })->create();
