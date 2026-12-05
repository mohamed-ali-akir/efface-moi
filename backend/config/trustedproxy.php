<?php

/*
 * Proxys de confiance, lus par le middleware TrustProxies à chaque requête (voir bootstrap/app.php).
 *
 * TRUSTED_PROXIES : adresses IP ou plages CIDR séparées par des virgules, par exemple
 * "10.0.0.0/8,192.0.2.10". Seules les requêtes venant de ces adresses peuvent fixer l'IP du visiteur
 * par X-Forwarded-For. Vide (par défaut) : aucun proxy de confiance, l'en-tête est ignoré.
 * "*" fait confiance à l'adresse qui appelle, quelle qu'elle soit : à réserver à un hébergement où
 * l'application n'est joignable qu'à travers le proxy.
 */

$proxies = array_values(array_filter(
    array_map(trim(...), explode(',', (string) env('TRUSTED_PROXIES', ''))),
    fn (string $proxy) => $proxy !== '',
));

return [
    'proxies' => match (true) {
        $proxies === [] => null,
        $proxies === ['*'] => '*',
        default => $proxies,
    },
];
