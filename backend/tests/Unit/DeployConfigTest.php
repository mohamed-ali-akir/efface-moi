<?php

use Symfony\Component\Process\Process;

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
    return ['Strict-Transport-Security', 'Content-Security-Policy', 'X-Frame-Options', 'X-Content-Type-Options', 'Referrer-Policy', 'Permissions-Policy'];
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

it('[B1.d] fournit un service systemd par worker : mail puis default, et scans', function () {
    $mail = deployFile('rgpd-queue.service');
    $scans = deployFile('rgpd-queue-scans.service');

    expect($mail)->toMatch('/^ExecStart=.*queue:work --queue=mail,default /m')
        ->and($scans)->toMatch('/^ExecStart=.*queue:work --queue=scans /m')
        // Un scan peut durer 10 min : seul le worker des scans a un délai long.
        ->and($scans)->toMatch('/--timeout=650/')
        ->and($mail)->not->toMatch('/--timeout=650/')
        ->and($mail)->toContain('Restart=always')->and($scans)->toContain('Restart=always');
})->group('B1.d');

it('[B1.d] documente l\'installation des deux workers, sur un serveur et sur alwaysdata', function () {
    $readme = deployFile('README.md');
    $alwaysdata = deployFile('alwaysdata/README.md');

    expect($readme)->toContain('rgpd-queue-scans.service')
        ->and($readme)->toContain('enable --now rgpd-queue rgpd-queue-scans')
        ->and($alwaysdata)->toContain('queue:work --queue=mail,default')
        ->and($alwaysdata)->toContain('queue:work --queue=scans')
        ->and($alwaysdata)->toContain('schedule:run');
})->group('B1.d');

it('instance de structure sur alwaysdata : le paquet reçoit un .htaccess servi à la racine (React et en-têtes)', function () {
    $process = new Process(['bash', base_path('../deploy/alwaysdata/structure-htaccess.sh'), '/']);
    $process->mustRun();
    $htaccess = str_replace("\r\n", "\n", $process->getOutput());

    expect($htaccess)->toContain("\n    RewriteBase /\n")
        ->not->toContain('RewriteBase /efface-moi/')
        ->toContain('RewriteRule ^(api|sanctum)(/|$) index.php [L]')
        ->toContain('RewriteRule ^ index.html [L]');
    foreach (securityHeaders() as $header) {
        expect($htaccess)->toContain("Header always set {$header} ");
    }
    // Et le script de déploiement de structure l'installe bien dans public/.
    expect(deployFile('alwaysdata/deploy-structure.sh'))
        ->toContain('bash deploy/alwaysdata/structure-htaccess.sh "$BASE_PATH" > "$BUILD/app/public/.htaccess"')
        // Même chemin pour le build du front que pour le .htaccess : un sous-dossier ne casse ni les fichiers ni /api.
        ->toContain('npm run build -- --base="$BASE_PATH"');

    $refused = new Process(['bash', base_path('../deploy/alwaysdata/structure-htaccess.sh'), 'sans-barre']);
    expect($refused->run())->not->toBe(0);
});
