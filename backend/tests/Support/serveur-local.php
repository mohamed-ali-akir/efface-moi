<?php

/*
 * Petit site de test, servi par "php -S" (tests/Unit/SafeHttpClientCurlTest.php).
 * Il permet de vérifier SafeHttpClient avec une vraie requête cURL, sans Http::fake.
 */

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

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
