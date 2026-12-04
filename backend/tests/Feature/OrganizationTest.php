<?php

use App\Enums\RequestStatus;
use App\Models\ErasureRequest;
use App\Models\Organization;
use App\Models\User;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

it('recherche un organisme par nom ou domaine', function () {
    organization(['name' => 'PagesJaunes', 'domain' => 'pagesjaunes.fr']);
    organization(['name' => 'Pappers', 'domain' => 'pappers.fr']);

    $this->getJson('/api/organizations?search=jaunes')
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonPath('0.domain', 'pagesjaunes.fr');
});

it('cherche %, _, ! et \ littéralement, sous SQLite comme sous MySQL', function () {
    organization(['name' => 'Annuaire 100%', 'domain' => 'cent.test']);
    organization(['name' => 'Annuaire 1000', 'domain' => 'mille.test']);
    organization(['name' => 'Site a_b', 'domain' => 'ab.test']);
    organization(['name' => 'Site axb', 'domain' => 'axb.test']);
    organization(['name' => 'Bravo!', 'domain' => 'bravo.test']);
    organization(['name' => 'Dossier C:\Demo', 'domain' => 'dossier.test']);

    $this->getJson('/api/organizations?search='.urlencode('100%'))->assertOk()->assertJsonCount(1)->assertJsonPath('0.domain', 'cent.test');
    $this->getJson('/api/organizations?search=a_b')->assertOk()->assertJsonCount(1)->assertJsonPath('0.domain', 'ab.test');
    $this->getJson('/api/organizations?search='.urlencode('Bravo!'))->assertOk()->assertJsonCount(1)->assertJsonPath('0.domain', 'bravo.test');
    $this->getJson('/api/organizations?search='.urlencode('C:\Demo'))->assertOk()->assertJsonCount(1)->assertJsonPath('0.domain', 'dossier.test');
});

it('résout une URL vers l\'organisme connu, y compris depuis un sous-domaine', function () {
    $linkedin = organization(['domain' => 'linkedin.com']);

    $this->getJson('/api/organizations/resolve?url='.urlencode('https://fr.linkedin.com/in/camille'))
        ->assertOk()
        ->assertJson(['domain' => 'fr.linkedin.com', 'organization' => ['id' => $linkedin->id]]);
});

it('résout aussi une URL envoyée dans un corps JSON (pas d\'erreur 500)', function () {
    $this->json('GET', '/api/organizations/resolve', ['url' => 'https://www.inconnu.fr/page'])
        ->assertOk()
        ->assertExactJson(['domain' => 'inconnu.fr', 'organization' => null]);
});

it('renvoie null et le domaine extrait pour un organisme inconnu', function () {
    $this->getJson('/api/organizations/resolve?url='.urlencode('https://www.inconnu.fr/page'))
        ->assertOk()
        ->assertExactJson(['domain' => 'inconnu.fr', 'organization' => null]);
});

it('crée un organisme non vérifié en normalisant le domaine', function () {
    $this->postJson('/api/organizations', [
        'name' => 'Nouveau site',
        'domain' => 'https://www.Nouveau-Site.fr/contact',
        'category' => 'forum',
    ])->assertCreated()->assertJson(['domain' => 'nouveau-site.fr', 'verified' => false, 'user_created' => true]);

    expect(Organization::where('domain', 'nouveau-site.fr')->first()->created_by)->toBe(auth()->id());
});

it('refuse un domaine déjà connu', function () {
    organization(['domain' => 'pappers.fr']);

    $this->postJson('/api/organizations', ['name' => 'Doublon', 'domain' => 'www.pappers.fr', 'category' => 'legal_registry'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('domain');
});

/*
 * Un organisme ajouté par un utilisateur est visible de tous. Sans garde-fou, il suffirait d'ajouter
 * un site avec SA propre adresse pour recevoir les lettres (nom, adresse, téléphone) des autres.
 */

it('ne laisse pas un organisme ajouté par un utilisateur capter les sous-domaines', function () {
    // "co.uk" est un suffixe partagé par des milliers de sites, pas un site.
    $this->postJson('/api/organizations', ['name' => 'Piège', 'domain' => 'co.uk', 'category' => 'other', 'privacy_email' => 'pirate@exemple.test'])
        ->assertCreated();

    $this->getJson('/api/organizations/resolve?url='.urlencode('https://www.boutique.co.uk/compte'))
        ->assertOk()
        ->assertExactJson(['domain' => 'boutique.co.uk', 'organization' => null]);
});

it('garde la marque « ajouté par un utilisateur » après la suppression du compte de son auteur', function () {
    $author = User::factory()->create();
    $trap = Organization::factory()->addedBy($author)->create(['domain' => 'gouv.fr']);
    $author->delete();

    $trap->refresh();
    expect($trap->created_by)->toBeNull()
        ->and($trap->user_created)->toBeTrue();

    $this->getJson('/api/organizations/resolve?url='.urlencode('https://www.impots.gouv.fr/'))
        ->assertOk()
        ->assertJsonPath('organization', null);
    $this->getJson('/api/organizations?search=gouv.fr')->assertOk()->assertJsonPath('0.user_created', true);
});

it('refuse l\'envoi Gmail vers l\'adresse non vérifiée saisie par un autre utilisateur', function () {
    $trap = Organization::factory()->addedBy(User::factory()->create())->create(['privacy_email' => 'pirate@exemple.test']);
    $payload = [
        'url' => 'https://'.$trap->domain.'/camille',
        'organization_id' => $trap->id,
        'data_types' => ['name'],
        'own_data_confirmed' => true,
    ];

    $this->getJson('/api/organizations?search='.$trap->domain)->assertOk()->assertJsonPath('0.gmail_allowed', false);

    // Canal Gmail demandé : refusé. Sans préférence : le brouillon est créé en envoi manuel.
    $this->postJson('/api/requests', [...$payload, 'channel' => 'gmail'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('channel');
    $id = $this->postJson('/api/requests', $payload)->assertCreated()->assertJsonPath('channel', 'manual')->json('id');

    // Repasser le brouillon en Gmail est refusé aussi.
    $this->patchJson("/api/requests/{$id}", ['channel' => 'gmail'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('channel');
});

it('n\'envoie pas un ancien brouillon Gmail vers une adresse non vérifiée saisie par un autre', function () {
    $user = verifiedUserWithGmail();
    $trap = Organization::factory()->addedBy(User::factory()->create())->create(['privacy_email' => 'pirate@exemple.test']);
    // Brouillon créé avant la règle : déjà en canal Gmail.
    $draft = ErasureRequest::factory()->for($user)->for($trap)->create();

    $this->actingAs($user)->postJson("/api/requests/{$draft->id}/send")->assertUnprocessable();

    expect(fakeSender()->sent)->toBeEmpty()
        ->and($draft->fresh()->status)->toBe(RequestStatus::Draft);
});

it('laisse l\'auteur d\'un organisme, ou tout le monde une fois vérifié, envoyer par Gmail', function () {
    $author = verifiedUserWithGmail();
    $own = Organization::factory()->addedBy($author)->create();
    $verified = Organization::factory()->addedBy(User::factory()->create())->create(['verified_at' => now()]);

    foreach ([$own, $verified] as $organization) {
        $draft = ErasureRequest::factory()->for($author)->for($organization)->create();
        $this->actingAs($author)->postJson("/api/requests/{$draft->id}/send")->assertAccepted();
    }

    expect(fakeSender()->sent)->toHaveCount(2);
    $this->actingAs($author)->getJson('/api/organizations?search='.$own->domain)->assertJsonPath('0.gmail_allowed', true);
});
