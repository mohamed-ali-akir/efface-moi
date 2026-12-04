<?php

use App\Services\Web\RobotsTxt;
use App\Services\Web\UnsafeUrlException;
use App\Services\Web\UrlGuard;
use App\Services\Web\UrlNormalizer;
use Tests\Support\FakeHostResolver;

describe('UrlGuard (protection SSRF)', function () {
    it('accepte une URL publique et donne l\'IP à épingler', function () {
        $guarded = (new UrlGuard(new FakeHostResolver))->check('https://exemple.test/page');

        expect($guarded->host)->toBe('exemple.test')
            ->and($guarded->port)->toBe(443)
            ->and($guarded->curlResolveEntry())->toBe('exemple.test:443:'.FakeHostResolver::PUBLIC_IP);
    });

    it('refuse les adresses internes, directes ou via le DNS', function (string $url, array $dns = []) {
        (new UrlGuard(new FakeHostResolver($dns)))->check($url);
    })->throws(UnsafeUrlException::class)->with([
        'localhost en IP' => ['http://127.0.0.1/admin'],
        'métadonnées cloud' => ['http://169.254.169.254/latest/meta-data'],
        'réseau privé' => ['http://192.168.1.1/'],
        'IPv6 locale' => ['http://[::1]/'],
        'IPv4 dans IPv6' => ['http://[::ffff:127.0.0.1]/'],
        'nom qui pointe vers le réseau interne' => ['https://piege.exemple.test/', ['piege.exemple.test' => ['10.0.0.5']]],
        'une seule IP interne suffit' => ['https://mixte.exemple.test/', ['mixte.exemple.test' => ['93.184.215.14', '10.0.0.5']]],
        'plage opérateur (100.64/10)' => ['http://100.64.0.1/'],
        'NAT64 vers localhost' => ['http://[64:ff9b::7f00:1]/'],
        'NAT64 vers le réseau privé, via le DNS' => ['https://nat.exemple.test/', ['nat.exemple.test' => ['64:ff9b::a00:5']]],
        'NAT64 d\'usage local' => ['http://[64:ff9b:1::808:808]/'],
        'IPv4 « compatible » (::/96)' => ['http://[::a00:1]/'],
        'IPv4 en forme SIIT vers localhost' => ['http://[::ffff:0:7f00:1]/'],
        'IPv4 en forme SIIT vers le réseau privé, via le DNS' => ['https://siit.exemple.test/', ['siit.exemple.test' => ['::ffff:0:a00:5']]],
    ]);

    it('accepte une forme SIIT vers une IPv4 publique', function () {
        expect((new UrlGuard(new FakeHostResolver))->isPublic('::ffff:0:808:808'))->toBeTrue();
    });

    it('accepte une passerelle NAT64 vers une IPv4 publique', function () {
        expect((new UrlGuard(new FakeHostResolver))->isPublic('64:ff9b::808:808'))->toBeTrue();
    });

    it('refuse les schémas, ports et identifiants non autorisés', function (string $url) {
        (new UrlGuard(new FakeHostResolver))->check($url);
    })->throws(UnsafeUrlException::class)->with([
        'file' => ['file:///etc/passwd'],
        'gopher' => ['gopher://exemple.test/'],
        'port exotique' => ['http://exemple.test:8080/'],
        'identifiants' => ['https://admin:secret@exemple.test/'],
    ]);

    it('épingle une IPv6 entre crochets', function () {
        $guarded = (new UrlGuard(new FakeHostResolver(['v6.exemple.test' => ['2606:4700::1111']])))->check('https://v6.exemple.test/');

        expect($guarded->curlResolveEntry())->toBe('v6.exemple.test:443:[2606:4700::1111]');
    });
});

it('signale un domaine sans adresse', function () {
    (new UrlGuard(new FakeHostResolver(['vide.exemple.test' => []])))->check('https://vide.exemple.test/');
})->throws(UnsafeUrlException::class, 'Nom de domaine introuvable.');

describe('UrlNormalizer', function () {
    it('reconnaît deux écritures de la même page', function (string $a, string $b) {
        $normalizer = new UrlNormalizer;

        expect($normalizer->normalize($a))->toBe($normalizer->normalize($b))
            ->and($normalizer->hash($a))->toBe($normalizer->hash($b));
    })->with([
        'casse et port par défaut' => ['HTTPS://Exemple.TEST:443/page', 'https://exemple.test/page'],
        'barre finale et ancre' => ['https://exemple.test/page/#haut', 'https://exemple.test/page'],
        'paramètres de suivi' => ['https://exemple.test/p?utm_source=x&id=3&fbclid=y', 'https://exemple.test/p?id=3'],
        'ordre des paramètres' => ['https://exemple.test/p?b=2&a=1', 'https://exemple.test/p?a=1&b=2'],
    ]);

    it('distingue deux pages différentes', function () {
        $normalizer = new UrlNormalizer;

        expect($normalizer->hash('https://exemple.test/p?id=3'))->not->toBe($normalizer->hash('https://exemple.test/p?id=4'));
    });

    it('extrait le domaine sans www', function () {
        expect((new UrlNormalizer)->domain('https://www.PagesJaunes.fr/pros/1'))->toBe('pagesjaunes.fr');
    });
});

describe('RobotsTxt', function () {
    $robots = <<<'TXT'
        User-agent: *
        Disallow: /prive/
        Allow: /prive/public
        Disallow: /*.pdf$

        User-agent: AutreBot
        Disallow: /
        TXT;

    it('applique la règle la plus précise', function (string $path, bool $allowed) use ($robots) {
        expect(RobotsTxt::parse($robots, 'EffaceMoiBot')->allows('https://exemple.test'.$path))->toBe($allowed);
    })->with([
        'page libre' => ['/profil/camille', true],
        'dossier interdit' => ['/prive/dossier', false],
        'exception autorisée' => ['/prive/public/page', true],
        'joker et ancre de fin' => ['/docs/cv.pdf', false],
        'pdf suivi d\'un paramètre' => ['/docs/cv.pdf?v=2', true],
    ]);

    it('compare les jokers comme la norme', function (string $rule, string $path, bool $matches) {
        expect(RobotsTxt::parse("User-agent: *\nDisallow: {$rule}", 'EffaceMoiBot')->allows('https://exemple.test'.$path))
            ->toBe(! $matches);
    })->with([
        'préfixe' => ['/fish', '/fish.html', true],
        'préfixe, casse différente' => ['/fish', '/Fish.asp', false],
        'joker au milieu' => ['/*.php', '/dossier/index.php?x=1', true],
        'joker sans correspondance' => ['/*.php', '/dossier/', false],
        'ancre de fin' => ['/*.php$', '/index.php', true],
        'ancre de fin, suite en trop' => ['/*.php$', '/index.php5', false],
        'jokers répétés' => ['/a**b', '/axxb', true],
        '$ au milieu, pris à la lettre' => ['/a$b', '/a$b', true],
    ]);

    it('applique une règle à jokers multiples sans l\'ignorer sur une longue URL', function () {
        // Avec l'ancienne expression régulière, preg_match échouait (retour arrière épuisé) et la page était lue.
        $rule = '/'.str_repeat('*a', 30).'*b';
        $robots = RobotsTxt::parse("User-agent: *\nDisallow: {$rule}", 'EffaceMoiBot');

        expect($robots->allows('https://exemple.test/b'.str_repeat('a', 2000).'b'))->toBeFalse()
            ->and($robots->allows('https://exemple.test/b'.str_repeat('a', 2000)))->toBeTrue();
    });

    it('applique le groupe qui nous nomme plutôt que le groupe générique', function () {
        $rules = "User-agent: *\nDisallow:\n\nUser-agent: EffaceMoiBot\nDisallow: /annuaire/";

        expect(RobotsTxt::parse($rules, 'EffaceMoiBot')->allows('https://exemple.test/annuaire/x'))->toBeFalse()
            ->and(RobotsTxt::parse($rules, 'EffaceMoiBot')->allows('https://exemple.test/autre'))->toBeTrue();
    });

    it('suit un groupe qui nous nomme avec un « Disallow: » vide, sans retomber sur le groupe générique', function () {
        $rules = "User-agent: *\nDisallow: /\n\nUser-agent: EffaceMoiBot\nDisallow:";

        expect(RobotsTxt::parse($rules, 'EffaceMoiBot')->allows('https://exemple.test/page'))->toBeTrue()
            ->and(RobotsTxt::parse($rules, 'AutreBot')->allows('https://exemple.test/page'))->toBeFalse();
    });

    it('ne prend pas pour lui un groupe à l\'agent vide ou qui ne le nomme qu\'en partie', function (string $agent) {
        $rules = "User-agent: *\nDisallow: /\n\nUser-agent: {$agent}\nAllow: /";

        expect(RobotsTxt::parse($rules, 'EffaceMoiBot')->allows('https://exemple.test/page'))->toBeFalse();
    })->with([
        'agent vide' => [''],
        'morceau du nom' => ['bot'],
    ]);

    it('reconnaît son nom suivi d\'une version', function () {
        $rules = "User-agent: *\nDisallow: /\n\nUser-agent: EffaceMoiBot/2.0\nAllow: /";

        expect(RobotsTxt::parse($rules, 'EffaceMoiBot')->allows('https://exemple.test/page'))->toBeTrue();
    });

    it('gère plusieurs User-agent pour un même groupe', function () {
        $rules = "User-agent: AutreBot\nUser-agent: *\nDisallow: /";

        expect(RobotsTxt::parse($rules, 'EffaceMoiBot')->allows('https://exemple.test/'))->toBeFalse();
    });

    it('lit un robots.txt enregistré avec une marque d\'ordre UTF-8 (BOM)', function () {
        $rules = "\u{FEFF}User-agent: *\nDisallow: /annuaire/";

        expect(RobotsTxt::parse($rules, 'EffaceMoiBot')->allows('https://exemple.test/annuaire/camille'))->toBeFalse();
    });
});
