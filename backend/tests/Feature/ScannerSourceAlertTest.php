<?php

use App\Enums\FindingSource;
use App\Enums\ScanTrigger;
use App\Models\User;
use App\Notifications\ScannerSourceDown;
use App\Services\Identity\Identity;
use App\Services\Scanner\FindingRecorder;
use App\Services\Scanner\Scanner;
use App\Services\Scanner\Sources\ScanSource;
use Illuminate\Support\Facades\Notification;

/*
 * Une source du scanner en échec plusieurs scans de suite (clé expirée, service en panne) prévient
 * les admins, une seule fois, au lieu de produire des rapports incomplets sans que personne le sache.
 */

/** Source qui échoue tant que $failing[0] vaut true (modifiable entre deux scans). */
function switchableSource(FindingSource $key, array &$failing): ScanSource
{
    return new class($key, $failing) implements ScanSource
    {
        public function __construct(private FindingSource $source, private array &$failing) {}

        public function key(): FindingSource
        {
            return $this->source;
        }

        public function scan(Identity $identity): array
        {
            if ($this->failing[0]) {
                throw new RuntimeException('Service indisponible');
            }

            return [];
        }
    };
}

function scanWith(User $user, array $sources): void
{
    $scan = $user->scans()->create(['trigger' => ScanTrigger::Manual]);
    (new Scanner($sources, app(FindingRecorder::class)))->run($scan);
}

it('[B2.d] alerte les admins au 3e échec consécutif d\'une source, une seule fois', function () {
    Notification::fake();
    $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
    $agent = User::factory()->create(['email_verified_at' => now()]);
    $failing = [true];
    $healthy = [false];
    $sources = [switchableSource(FindingSource::WebSearch, $failing), switchableSource(FindingSource::CompanyRegistry, $healthy)];

    scanWith($agent, $sources);
    scanWith($agent, $sources);
    Notification::assertNothingSent();

    scanWith($agent, $sources);
    Notification::assertSentTo($admin, ScannerSourceDown::class, fn (ScannerSourceDown $n) => $n->source === 'web_search'
        && $n->failures === 3 && $n->error === 'RuntimeException');
    Notification::assertNotSentTo($agent, ScannerSourceDown::class);

    // 4e et 5e échecs : pas de nouvelle alerte (déjà prévenu).
    scanWith($agent, $sources);
    scanWith($agent, $sources);
    Notification::assertSentToTimes($admin, ScannerSourceDown::class, 1);
})->group('B2.d');

it('[B2.d] un succès remet le compteur à zéro : des échecs non consécutifs n\'alertent pas', function () {
    Notification::fake();
    $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
    $agent = User::factory()->create(['email_verified_at' => now()]);
    $failing = [true];
    $sources = [switchableSource(FindingSource::WebSearch, $failing)];

    scanWith($agent, $sources);
    scanWith($agent, $sources);
    $failing[0] = false;
    scanWith($agent, $sources);
    $failing[0] = true;
    scanWith($agent, $sources);
    scanWith($agent, $sources);
    Notification::assertNothingSent();

    // Après rétablissement puis 3 nouveaux échecs, la panne est de nouveau signalée.
    scanWith($agent, $sources);
    Notification::assertSentToTimes($admin, ScannerSourceDown::class, 1);
})->group('B2.d');

it('[B2.d] l\'alerte part sur la file mail et ne contient aucune identité recherchée', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $notification = new ScannerSourceDown('web_search', 3, 'ConnectionException');
    $mail = $notification->toMail($admin);
    $text = implode("\n", [$mail->subject, ...$mail->introLines, ...$mail->outroLines]);

    expect($notification->queue)->toBe('mail')
        ->and($text)->toContain('web_search')->toContain('3 scans de suite')
        ->and($text)->not->toContain('@');
})->group('B2.d');
