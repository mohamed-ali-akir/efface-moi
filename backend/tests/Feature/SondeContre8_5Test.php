<?php

it('sonde C8.5 : deploy-structure.sh construit le front pour le même chemin de base que le .htaccess qu\'il génère', function () {
    $script = file_get_contents(base_path('../deploy/alwaysdata/deploy-structure.sh'));

    $htaccessUsesBasePath = str_contains($script, 'structure-htaccess.sh "${BASE_PATH:-/}"');
    $frontUsesBasePath = preg_match('/npm run build[^\n]*--base=("|)\$\{?BASE_PATH/', $script) === 1;

    expect(! $htaccessUsesBasePath || $frontUsesBasePath)->toBeTrue(
        'BASE_PATH=/dossier/ donne RewriteBase /dossier/ dans le .htaccess, mais le front est construit sans --base : '
        .'ses fichiers et ses appels /api restent à la racine');
});
