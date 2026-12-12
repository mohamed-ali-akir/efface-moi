<?php

use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;

/*
 * Inventaire de TOUTES les routes : aucune ne doit être ouverte par erreur.
 * Une route ajoutée sans protection et sans entrée justifiée ci-dessous fait échouer ce test.
 */

/** Routes publiques, chacune justifiée (méthode + URI). */
const PUBLIC_ROUTES = [
    'GET api/meta' => 'drapeaux du front (démo, mode, inscription ouverte), sans donnée personnelle',
    'GET api/legal' => 'mentions légales et confidentialité de la structure (404 hors mode structure), sans donnée d\'usager',
    'POST api/demo' => 'entrée dans le compte fictif de la démo (refusée hors démo)',
    'POST api/register' => 'inscription (403 en mode structure)',
    'POST api/login' => 'connexion',
    'POST api/forgot-password' => 'demande de lien, réponse neutre',
    'POST api/reset-password' => 'réinitialisation par jeton',
    'GET api/email/verify/{user}/{hash}' => 'lien de vérification signé (ValidateSignature)',
    'GET api/invitations/{token}' => 'lecture d\'une invitation par son jeton',
    'POST api/invitations/{token}/accept' => 'acceptation d\'une invitation par son jeton',
    'GET sanctum/csrf-cookie' => 'jeton CSRF du front',
    'GET up' => 'contrôle de santé',
];

/**
 * Routes connectées accessibles sans adresse vérifiée : le compte lui-même, pour pouvoir vérifier
 * l'adresse, corriger son profil, exporter ou supprimer ses données.
 */
const UNVERIFIED_ROUTES = [
    'POST api/logout' => 'déconnexion',
    'GET api/user' => 'session courante (le front y lit email_verified)',
    'POST api/email/verification-notification' => 'renvoi du lien de vérification',
    'GET api/profile' => 'profil',
    'PUT api/profile' => 'profil',
    'DELETE api/google-account' => 'déconnexion de Gmail',
    'DELETE api/me' => 'suppression du compte',
    'GET api/me/export' => 'export de ses données (art. 15 et 20)',
    'GET api/email/verify' => 'redirection vers les paramètres pour une navigation non vérifiée',
];

/** @return array<string, RoutingRoute> clé « MÉTHODE uri » */
function inventory(): array
{
    $routes = [];
    foreach (Route::getRoutes()->getRoutes() as $route) {
        $method = collect($route->methods())->reject(fn (string $m) => $m === 'HEAD')->first();
        $routes[$method.' '.$route->uri()] = $route;
    }
    ksort($routes);

    return $routes;
}

/** @return list<string> */
function middlewareOf(RoutingRoute $route): array
{
    return array_values(array_filter($route->gatherMiddleware(), 'is_string'));
}

/**
 * @param  array<string, RoutingRoute>  $routes
 * @return list<string> routes en défaut, avec la raison
 */
function unprotectedRoutes(array $routes): array
{
    $problems = [];
    foreach ($routes as $key => $route) {
        if (array_key_exists($key, PUBLIC_ROUTES)) {
            continue;
        }
        $middleware = middlewareOf($route);
        $missing = array_values(array_diff(['auth:sanctum', 'active'], $middleware));
        if (! array_key_exists($key, UNVERIFIED_ROUTES) && ! in_array('verified', $middleware, true)) {
            $missing[] = 'verified';
        }
        if ($missing !== []) {
            $problems[] = $key.' : manque '.implode(', ', $missing);
        }
    }

    return $problems;
}

it('[C1.a] exige auth:sanctum, e-mail vérifié et compte actif sur toute route hors liste blanche', function () {
    $routes = inventory();

    expect(count($routes))->toBeGreaterThan(40)
        ->and(unprotectedRoutes($routes))->toBe([]);

    // Les listes blanches ne gardent pas d'entrée morte (route supprimée ou renommée).
    expect(array_diff(array_keys(PUBLIC_ROUTES + UNVERIFIED_ROUTES), array_keys($routes)))->toBe([]);
})->group('C1.a');

it('[C1.a] vérifie le jeton des routes publiques qui en ont un', function () {
    $routes = inventory();

    expect(middlewareOf($routes['GET api/email/verify/{user}/{hash}']))->toContain('signed')
        ->and(middlewareOf($routes['GET api/invitations/{token}']))->toContain('throttle:guest-forms')
        ->and(middlewareOf($routes['POST api/invitations/{token}/accept']))->toContain('throttle:guest-forms');
})->group('C1.a');

it('[C1.b] place toute route d\'administration sous role:admin', function () {
    $admin = array_filter(
        inventory(),
        fn (RoutingRoute $route) => str_starts_with($route->uri(), 'api/admin') || str_starts_with((string) $route->getName(), 'admin.'),
    );

    expect($admin)->toHaveCount(11);
    foreach ($admin as $key => $route) {
        expect([$key => middlewareOf($route)])->each->toContain('role:admin');
    }
})->group('C1.b');

it('[C1.c] fait échouer l\'inventaire dès qu\'une route est ajoutée sans protection', function () {
    Route::get('/api/oubliee', fn () => 'ouverte');
    Route::middleware(['auth:sanctum', 'active'])->get('/api/sans-verification', fn () => 'presque');
    Route::middleware(['auth:sanctum', 'active', 'verified'])->get('/api/admin/fuite', fn () => 'admin')->name('admin.fuite');
    Route::getRoutes()->refreshNameLookups();

    $routes = inventory();

    expect(unprotectedRoutes($routes))->toBe([
        'GET api/oubliee : manque auth:sanctum, active, verified',
        'GET api/sans-verification : manque verified',
    ])->and(middlewareOf($routes['GET api/admin/fuite']))->not->toContain('role:admin');

    // Et la vraie route sans protection répond bien à un visiteur : c'est ce que l'inventaire empêche.
    $this->getJson('/api/oubliee')->assertOk();
})->group('C1.c');
