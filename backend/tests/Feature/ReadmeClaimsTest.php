<?php

use App\Enums\ScanTrigger;
use App\Jobs\SendErasureRequestJob;
use App\Models\Scan;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

/*
 * Affirmations du README que les autres tests ne couvraient pas encore (relecture du tour 26).
 */

it('README : en mode structure, scans:run-scheduled ne lance aucune recherche automatique', function () {
    Queue::fake();
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->profile->update(['auto_scan' => true]);
    config(['app.mode' => 'structure']);

    $this->artisan('scans:run-scheduled')->assertSuccessful();

    expect(Scan::count())->toBe(0);

    // Témoin : hors mode structure, le même utilisateur a bien sa recherche automatique.
    config(['app.mode' => 'particulier']);
    $this->artisan('scans:run-scheduled')->assertSuccessful();
    expect(Scan::count())->toBe(1);
});

it('README : l\'historique des recherches est supprimé 12 mois après chaque recherche', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);
    $old = $user->scans()->create(['trigger' => ScanTrigger::Manual]);
    $old->forceFill(['created_at' => now()->subMonths(12)->subDay()])->save();
    $recent = $user->scans()->create(['trigger' => ScanTrigger::Manual]);
    $recent->forceFill(['created_at' => now()->subMonths(11)])->save();

    $this->artisan('model:prune', ['--model' => [Scan::class]])->assertSuccessful();

    expect(Scan::pluck('id')->all())->toBe([$recent->id]);
});

it('README : un envoi en erreur temporaire est retenté deux fois, après 1 puis 5 minutes', function () {
    $job = (new ReflectionClass(SendErasureRequestJob::class))->newInstanceWithoutConstructor();

    expect($job->tries)->toBe(3)->and($job->backoff)->toBe([60, 300]);
});

it('README : chaque fichier de test cité comme preuve existe', function () {
    $root = dirname(base_path());
    $readme = (string) file_get_contents($root.'/README.md');
    preg_match_all('/`(?:tests\/(?:Unit|Feature)\/)?([A-Za-z*]+(?:Test\.php|\.test\.tsx))`/', $readme, $m);

    expect($m[1])->not->toBeEmpty();
    foreach (array_unique($m[1]) as $file) {
        $found = glob($root.'/backend/tests/*/'.$file) ?: glob($root.'/frontend/src/*/'.$file) ?: glob($root.'/frontend/src/*/*/'.$file);
        expect($found)->not->toBeEmpty("{$file} cité dans le README introuvable");
    }
});

it('README : aucun nombre de tests écrit à la main (même motif que scripts/grille.py, E1.a)', function () {
    $readme = (string) file_get_contents(dirname(base_path()).'/README.md');

    preg_match('/\d[\d\s]*\s*(tests?|essais)\b|\b(tests?|pest|vitest)\s*[:=(]\s*\d/i', $readme, $m);

    expect($m)->toBe([], 'nombre de tests dans le README : « '.($m[0] ?? '').' »');
});
