<?php

use App\Jobs\SendErasureRequestJob;
use App\Models\ErasureRequest;
use App\Models\User;
use App\Notifications\DeadlinePassed;
use Illuminate\Support\Facades\DB;

/*
 * README « Pas de données personnelles dans les journaux » : la vraie file "database", comme en production.
 * Les jobs ne stockent que des identifiants ; l'invitation et la réinitialisation, envoyées à une adresse,
 * sont chiffrées dans la file.
 */

beforeEach(function () {
    config(['queue.default' => 'database']);
});

function payloads(): string
{
    return DB::table('jobs')->pluck('payload')->implode("\n");
}

it('README : un job d\'envoi et une alerte ne mettent en file que des identifiants', function () {
    $user = User::factory()->create(['name' => 'Camille Témoin', 'email' => 'camille.temoin@exemple.test', 'email_verified_at' => now()]);
    $request = ErasureRequest::factory()->for($user)->create();

    SendErasureRequestJob::dispatch($request);
    $user->notify(new DeadlinePassed($request));

    expect(DB::table('jobs')->count())->toBe(2)
        ->and(payloads())->not->toContain('camille.temoin@exemple.test')
        ->and(payloads())->not->toContain('Camille Témoin')
        ->and(payloads())->not->toContain($request->subject);
});

it('README : l\'adresse et le lien d\'une invitation sont chiffrés dans la file', function () {
    config(['app.mode' => 'structure']);
    $admin = User::factory()->admin()->create(['email_verified_at' => now()]);

    $this->actingAs($admin)
        ->postJson('/api/admin/invitations', ['email' => 'invitee.temoin@exemple.test', 'role' => 'agent'])
        ->assertCreated();

    expect(DB::table('jobs')->count())->toBe(1)
        ->and(payloads())->not->toContain('invitee.temoin@exemple.test')
        ->and(payloads())->not->toContain('/invitations/');
});

it('README : l\'adresse et le lien de réinitialisation du mot de passe sont chiffrés dans la file', function () {
    $user = User::factory()->create(['email' => 'oubli.temoin@exemple.test', 'email_verified_at' => now()]);

    $this->postJson('/api/forgot-password', ['email' => $user->email])->assertOk();

    expect(DB::table('jobs')->count())->toBe(1)
        ->and(payloads())->not->toContain('oubli.temoin@exemple.test')
        ->and(payloads())->not->toContain('reset-password');
});
