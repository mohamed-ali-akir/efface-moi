<?php

use App\Enums\LegalGround;
use App\Enums\OrganizationCategory;
use App\Enums\ProcessingBasis;
use App\Enums\RequestKind;
use App\Models\Organization;
use App\Services\LegalAdvisor;
use App\Services\Web\UnsafeUrlException;
use App\Services\Web\UrlGuard;
use Tests\Support\FakeHostResolver;

/*
 * Cas limites de la garde SSRF et des avertissements juridiques, écrits à partir des mutants que la CI
 * (pest --mutate, étape [E3.c]) laissait survivre : chaque test échoue si la règle visée est affaiblie.
 */

function guard(array $dns = []): UrlGuard
{
    return new UrlGuard(new FakeHostResolver($dns));
}

function refusal(string $url, array $dns = []): string
{
    try {
        guard($dns)->check($url);
    } catch (UnsafeUrlException $e) {
        return $e->getMessage();
    }

    return 'acceptée';
}

it('refuse une URL illisible ou sans hôte, avec le bon motif', function () {
    expect(refusal('http:///page'))->toBe('URL invalide.')
        ->and(refusal('mailto:dpo@exemple.test'))->toBe('URL invalide.')
        ->and(refusal('//exemple.test/sans-schema'))->toBe('URL invalide.');
});

it('accepte un schéma écrit en majuscules, et le rend en minuscules', function () {
    $guarded = guard()->check('HTTPS://exemple.test/page');

    expect($guarded->scheme)->toBe('https')->and($guarded->port)->toBe(443);
});

it('refuse un identifiant seul, un mot de passe seul, ou les deux', function () {
    expect(refusal('https://bob@exemple.test/'))->toBe('Les identifiants dans une URL ne sont pas acceptés.')
        ->and(refusal('https://:secret@exemple.test/'))->toBe('Les identifiants dans une URL ne sont pas acceptés.')
        ->and(refusal('https://bob:secret@exemple.test/'))->toBe('Les identifiants dans une URL ne sont pas acceptés.');
});

it('n\'accepte que le port par défaut de chaque schéma', function () {
    expect(guard()->check('http://exemple.test:80/')->port)->toBe(80)
        ->and(guard()->check('https://exemple.test:443/')->port)->toBe(443)
        ->and(refusal('https://exemple.test:80/'))->toBe('Port non autorisé.')
        ->and(refusal('http://exemple.test:443/'))->toBe('Port non autorisé.')
        ->and(refusal('https://exemple.test:8443/'))->toBe('Port non autorisé.');
});

it('résout le nom d\'hôte en minuscules : une majuscule ne contourne pas un nom interne', function () {
    $dns = ['interne.exemple.test' => ['10.0.0.5']];

    expect(refusal('https://INTERNE.Exemple.test/', $dns))->toBe('Adresse non publique refusée.')
        ->and(guard()->check('https://Public.Exemple.TEST/')->host)->toBe('public.exemple.test');
});

it('une IP écrite dans l\'URL est vérifiée telle quelle, sans DNS', function () {
    $guarded = guard(['93.184.215.14' => []])->check('https://93.184.215.14/');

    expect($guarded->ip)->toBe('93.184.215.14')
        ->and(refusal('https://127.0.0.1/'))->toBe('Adresse non publique refusée.')
        ->and(refusal('https://[::1]/'))->toBe('Adresse non publique refusée.');
});

it('une IPv4 dans une IPv6 (::ffff:a.b.c.d) est jugée sur son IPv4', function () {
    expect(guard()->isPublic('::ffff:8.8.8.8'))->toBeTrue()
        ->and(guard()->isPublic('::FFFF:8.8.8.8'))->toBeTrue()
        ->and(guard()->isPublic('::ffff:127.0.0.1'))->toBeFalse()
        ->and(guard()->isPublic('::ffff:10.1.2.3'))->toBeFalse()
        ->and(guard()->isPublic('8.8.8.8'))->toBeTrue()
        ->and(guard()->isPublic('100.64.0.1'))->toBeFalse()
        ->and(guard()->isPublic('192.168.1.1'))->toBeFalse()
        ->and(guard()->isPublic('pas-une-ip'))->toBeFalse();
});

it('avertissements : message complet et code pour chaque catégorie, effacement seulement', function () {
    $advisor = new LegalAdvisor;
    $org = fn (OrganizationCategory $c, bool $verified = true) => Organization::factory()->category($c)->make(['verified_at' => $verified ? now() : null]);

    $registry = $advisor->warnings($org(OrganizationCategory::LegalRegistry));
    expect($registry)->toHaveCount(1)
        ->and($registry[0]['code'])->toBe('legal_publication')
        ->and($registry[0]['message'])->toContain('art. 17.3.b');

    $press = $advisor->warnings($org(OrganizationCategory::Press));
    expect($press[0]['code'])->toBe('freedom_of_expression')->and($press[0]['message'])->toContain('art. 17.3.a');

    $engine = $advisor->warnings($org(OrganizationCategory::SearchEngine));
    expect($engine[0]['code'])->toBe('dereferencing_form')->and($engine[0]['message'])->toContain('déréférencement');

    $unverified = $advisor->warnings($org(OrganizationCategory::Directory, verified: false));
    expect($unverified)->toBe([[
        'code' => 'unverified_contact',
        'message' => 'Les coordonnées de cet organisme n\'ont pas été vérifiées. Vérifiez l\'adresse sur sa politique de confidentialité avant d\'envoyer.',
    ]]);

    expect($advisor->warnings($org(OrganizationCategory::Press), RequestKind::Access))->toBe([])
        ->and($advisor->warnings($org(OrganizationCategory::Directory)))->toBe([]);
});

it('motifs incompatibles : liste réindexée, opposition à la prospection selon le marketing', function () {
    $advisor = new LegalAdvisor;
    $grounds = [LegalGround::NoLongerNecessary, LegalGround::MarketingObjection, LegalGround::ConsentWithdrawn];

    expect($advisor->incompatibleGrounds($grounds, ProcessingBasis::Consent, marketing: false))->toBe([LegalGround::MarketingObjection])
        ->and($advisor->incompatibleGrounds($grounds, ProcessingBasis::Consent, marketing: true))->toBe([])
        ->and($advisor->incompatibleGrounds($grounds, ProcessingBasis::Contract, marketing: true))->toBe([LegalGround::ConsentWithdrawn]);
});
