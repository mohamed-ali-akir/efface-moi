<?php

/*
 * Fichiers de déploiement (deploy/) : rien ne les exécute en CI, ces tests vérifient leurs règles
 * importantes en lisant le texte.
 */

function deployFile(string $path): string
{
    return str_replace("\r\n", "\n", (string) file_get_contents(base_path('../deploy/'.$path)));
}

/** @return list<string> */
function securityHeaders(): array
{
    return ['Strict-Transport-Security', 'Content-Security-Policy', 'X-Frame-Options', 'X-Content-Type-Options', 'Referrer-Policy'];
}

it('Nginx transmet le contrôle de santé /up à Laravel', function () {
    preg_match('/location ~ (\S+) \{\n(?:(?!\n    \}).)*?fastcgi_pass/s', deployFile('nginx.conf'), $match);

    expect($match)->not->toBeEmpty();
    $pattern = '#'.$match[1].'#';
    expect(preg_match($pattern, '/up'))->toBe(1)
        ->and(preg_match($pattern, '/api/me'))->toBe(1)
        ->and(preg_match($pattern, '/sanctum/csrf-cookie'))->toBe(1)
        ->and(preg_match($pattern, '/upload'))->toBe(0)
        ->and(preg_match($pattern, '/requests/12'))->toBe(0);
});

it('le .htaccess de la démo envoie les mêmes en-têtes de sécurité que Nginx', function () {
    $htaccess = deployFile('alwaysdata/.htaccess');
    $nginx = deployFile('nginx.conf');

    foreach (securityHeaders() as $header) {
        preg_match('/add_header '.$header.' (".*?") always;/', $nginx, $nginxValue);
        expect($htaccess)->toContain("Header always set {$header} {$nginxValue[1]}");
    }
});

it('le déploiement alwaysdata cite le dossier distant dans la commande ssh', function () {
    $script = deployFile('alwaysdata/deploy.sh');

    expect($script)->toContain('rm -rf $REMOTE_DIR_Q/public/assets')
        ->and($script)->toContain("REMOTE_DIR_Q=\$(printf '%q' \"\$REMOTE_DIR\")")
        ->and($script)->not->toMatch('/ssh "\$SSH_TARGET" "[^"]*\$REMOTE_DIR[ \/&]/');
});
