<?php

/*
 * Petit site de test, servi par "php -S" (tests/Unit/SafeHttpClientCurlTest.php).
 * Il permet de vérifier SafeHttpClient avec une vraie requête cURL, sans Http::fake.
 */

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

// robots.txt : son comportement dépend du nom d'hôte demandé ("sauts5-xxxx.test", "gros-xxxx.test"…),
// pour que chaque test ait son propre site (et sa propre entrée de cache) sur le même serveur.
$site = strtok($_SERVER['HTTP_HOST'] ?? '', '-');
$regles = "User-agent: *\nDisallow: /prive/\n";

if (preg_match('#^/(?:robots\.txt|saut/(\d+))$#', $path, $m) === 1 && preg_match('/^sauts(\d+)$/', $site, $s) === 1) {
    // "sautsN" : /robots.txt mène aux règles après exactement N redirections (/saut/N-1, …, /saut/0).
    $reste = isset($m[1]) ? (int) $m[1] : (int) $s[1];
    if ($path === '/robots.txt' && $reste > 0) {
        header('Location: /saut/'.($reste - 1), true, 301);
    } elseif ($path !== '/robots.txt' && $reste > 0) {
        header('Location: /saut/'.($reste - 1), true, 302);
    } else {
        header('Content-Type: text/plain');
        echo $regles;
    }
    exit;
}

if ($path === '/robots.txt' && ($site === 'gros' || $site === 'grosgzip')) {
    // 2,1 Mo : une règle au début, 2 Mo de commentaires, une règle à la fin (au-delà des 500 premiers Kio).
    $contenu = "User-agent: *\nDisallow: /debut/\n".str_repeat("# commentaire de remplissage\n", 75000)."Disallow: /fin/\n";
    header('Content-Type: text/plain');
    if ($site === 'grosgzip') {
        header('Content-Encoding: gzip');
        $contenu = gzencode($contenu);
    }
    echo $contenu;
    exit;
}

switch ($path) {
    case '/page':
        header('Content-Type: text/html; charset=utf-8');
        // L'hôte demandé est renvoyé dans la page : le test vérifie que le nom (et non l'IP) a bien été envoyé.
        echo '<title>Page locale</title><p>Hôte demandé : '.htmlspecialchars($_SERVER['HTTP_HOST'] ?? '').'</p>';
        break;

    case '/redirection':
        header('Location: /page', true, 302);
        break;

    case '/sans-longueur':
        // Corps envoyé par morceaux, sans Content-Length : seule la lecture bornée peut l'arrêter.
        header('Content-Type: text/html');
        for ($i = 0; $i < 40; $i++) {
            echo str_repeat('a', 500);
            flush();
        }
        break;

    case '/longueur-annoncee':
        // Taille annoncée énorme : le téléchargement doit être coupé dès les en-têtes.
        header('Content-Type: text/html');
        header('Content-Length: 50000000');
        echo str_repeat('a', 100);
        break;

    case '/bombe-gzip':
        // Quelques centaines d'octets compressés, 200 000 une fois décompressés.
        header('Content-Type: text/html');
        header('Content-Encoding: gzip');
        echo gzencode(str_repeat('a', 200000));
        break;

    default:
        http_response_code(404);
}
