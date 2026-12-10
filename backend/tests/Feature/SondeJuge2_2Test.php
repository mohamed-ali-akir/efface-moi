<?php

use App\Models\User;
use Illuminate\Support\Facades\Http;

it('[J2.2] refuse toujours /api/register en 403 en mode structure, avant la validation et sans révéler les comptes existants', function () {
    config(['app.mode' => 'structure']);
    Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);
    User::factory()->create(['email' => 'juriste@asso.test']);

    $payload = [
        'first_name' => 'Camille',
        'last_name' => 'Martin',
        'password' => 'un-mot-de-passe-solide-42',
        'password_confirmation' => 'un-mot-de-passe-solide-42',
    ];

    fromSpa()->postJson('/api/register', [...$payload, 'email' => 'juriste@asso.test'])
        ->assertForbidden();

    fromSpa()->postJson('/api/register', [...$payload, 'email' => 'inconnu@asso.test'])
        ->assertForbidden();

    fromSpa()->postJson('/api/register', [])
        ->assertForbidden();
});
