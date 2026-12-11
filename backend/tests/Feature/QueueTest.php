<?php

use App\Jobs\SendErasureRequestJob;
use App\Jobs\VerifyErasureJob;
use App\Models\ErasureRequest;
use App\Models\User;
use App\Notifications\DeadlinePassed;
use App\Notifications\ResetPassword;
use App\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/*
 * Les autres tests utilisent la file "sync" : le job s'exécute tout de suite, avec le modèle
 * encore en mémoire. Ici on passe par la vraie file "database", comme en production :
 * le job ne stocke que l'id du modèle, et le worker le relit plus tard.
 */

beforeEach(function () {
    config(['queue.default' => 'database']);
});

function traiterLaFile(): void
{
    Artisan::call('queue:work', ['--once' => true, '--stop-when-empty' => true, '--queue' => 'mail,scans,default']);
}

it('abandonne sans erreur l\'envoi d\'une demande supprimée avant le passage du worker', function () {
    $user = verifiedUserWithGmail();
    $request = ErasureRequest::factory()->for($user)->create();

    SendErasureRequestJob::dispatch($request);
    $request->delete();
    traiterLaFile();

    expect(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0)
        ->and(fakeSender()->sent)->toBe([]);
});

it('abandonne sans erreur les jobs d\'un compte supprimé avant le passage du worker', function () {
    $user = verifiedUserWithGmail();
    $request = ErasureRequest::factory()->for($user)->create();

    SendErasureRequestJob::dispatch($request);
    VerifyErasureJob::dispatch($request);
    // Suppression du compte : la demande disparaît en cascade (clé étrangère).
    $user->delete();
    traiterLaFile();
    traiterLaFile();

    expect(ErasureRequest::count())->toBe(0)
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0)
        ->and(fakeSender()->sent)->toBe([]);
});

it('envoie normalement une demande toujours présente quand le worker passe', function () {
    $user = verifiedUserWithGmail();
    $request = ErasureRequest::factory()->for($user)->create();

    SendErasureRequestJob::dispatch($request);
    traiterLaFile();

    expect(DB::table('jobs')->count())->toBe(0)
        ->and(fakeSender()->sent)->toHaveCount(1);
});

it('abandonne sans erreur la notification d\'une demande supprimée avant le passage du worker', function () {
    $request = ErasureRequest::factory()->create();

    $request->user->notify(new DeadlinePassed($request));
    $request->delete();
    traiterLaFile();

    expect(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0);
});

it('met en file les e-mails de vérification et de réinitialisation, et les abandonne si le compte disparaît', function () {
    Mail::fake();
    $user = User::factory()->create();

    $user->notify(new VerifyEmail);
    $user->notify(new ResetPassword('jeton-secret'));

    // Rien n'est parti pendant la requête : les deux e-mails attendent le worker,
    // et le jeton de réinitialisation n'est pas lisible dans la table "jobs".
    expect(DB::table('jobs')->count())->toBe(2)
        ->and(DB::table('jobs')->pluck('payload')->implode(''))->not->toContain('jeton-secret');

    $user->delete();
    traiterLaFile();
    traiterLaFile();

    expect(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0);
});
