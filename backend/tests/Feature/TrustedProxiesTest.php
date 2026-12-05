<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
 * Proxys de confiance (TRUSTED_PROXIES, config/trustedproxy.php, bootstrap/app.php) : derrière le proxy
 * d'alwaysdata, les limiteurs doivent voir l'IP du visiteur, et un visiteur direct ne doit pas pouvoir
 * choisir son IP avec X-Forwarded-For. Adresses réservées à la documentation (RFC 5737) :
 * 192.0.2.10 joue le proxy, 203.0.113.x et 198.51.100.x les visiteurs.
 */

beforeEach(function () {
    Route::get('/test-ip', fn (Request $request) => $request->ip());
});

/** IP vue par Laravel pour une requête arrivant de $remoteAddr avec cet en-tête X-Forwarded-For. */
function seenIp(string $remoteAddr, string $forwardedFor): string
{
    return (string) test()->withServerVariables(['REMOTE_ADDR' => $remoteAddr])
        ->withHeader('X-Forwarded-For', $forwardedFor)
        ->get('/test-ip')->assertOk()->getContent();
}

/** Valeur de config('trustedproxy.proxies') calculée pour une valeur donnée de TRUSTED_PROXIES. */
function trustedProxiesFor(string $value): mixed
{
    $_SERVER['TRUSTED_PROXIES'] = $_ENV['TRUSTED_PROXIES'] = $value;
    putenv("TRUSTED_PROXIES={$value}");
    try {
        return (require base_path('config/trustedproxy.php'))['proxies'];
    } finally {
        unset($_SERVER['TRUSTED_PROXIES'], $_ENV['TRUSTED_PROXIES']);
        putenv('TRUSTED_PROXIES');
    }
}

it('ne fait confiance à aucun proxy par défaut : X-Forwarded-For est ignoré', function () {
    expect(config('trustedproxy.proxies'))->toBeNull()
        ->and(seenIp('192.0.2.10', '203.0.113.1'))->toBe('192.0.2.10');
});

it("lit l'IP réelle dans X-Forwarded-For quand la requête vient d'un proxy de confiance", function () {
    config(['trustedproxy.proxies' => ['192.0.2.10']]);

    expect(seenIp('192.0.2.10', '203.0.113.1'))->toBe('203.0.113.1')
        // Le proxy ajoute l'IP qui l'appelle à droite : une valeur inventée à gauche par le visiteur est ignorée.
        ->and(seenIp('192.0.2.10', '10.9.9.9, 203.0.113.1'))->toBe('203.0.113.1');
});

it("ignore X-Forwarded-For quand la requête ne vient pas d'un proxy de confiance", function () {
    config(['trustedproxy.proxies' => ['192.0.2.10']]);

    expect(seenIp('198.51.100.7', '203.0.113.1'))->toBe('198.51.100.7');
});

it('compte les entrées en démo par visiteur derrière le proxy, et non pour le proxy entier', function () {
    config(['app.demo' => true, 'trustedproxy.proxies' => ['192.0.2.10']]);
    $from = fn (string $visitor) => fromSpa()->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])
        ->withHeader('X-Forwarded-For', $visitor);

    foreach (range(1, 10) as $i) {
        $from('203.0.113.1')->postJson('/api/demo')->assertOk();
    }
    $from('203.0.113.1')->postJson('/api/demo')->assertTooManyRequests();
    // Un autre visiteur, derrière le même proxy, n'est pas bloqué.
    $from('203.0.113.2')->postJson('/api/demo')->assertOk();
});

it("sans proxy de confiance, changer X-Forwarded-For ne contourne pas la limite d'entrée en démo", function () {
    config(['app.demo' => true]);

    foreach (range(1, 10) as $i) {
        fromSpa()->withHeader('X-Forwarded-For', "203.0.113.{$i}")->postJson('/api/demo')->assertOk();
    }
    fromSpa()->withHeader('X-Forwarded-For', '203.0.113.99')->postJson('/api/demo')->assertTooManyRequests();
});

it('lit TRUSTED_PROXIES : liste séparée par des virgules, vide par défaut', function () {
    expect(trustedProxiesFor(''))->toBeNull()
        ->and(trustedProxiesFor(' , '))->toBeNull()
        ->and(trustedProxiesFor(' 10.0.0.0/8 , 192.0.2.10 '))->toBe(['10.0.0.0/8', '192.0.2.10'])
        ->and(trustedProxiesFor('*'))->toBe('*');
});
