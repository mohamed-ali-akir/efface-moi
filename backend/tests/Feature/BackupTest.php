<?php

use App\Enums\RequestStatus;
use App\Models\Beneficiary;
use App\Models\ErasureRequest;
use App\Models\Mandate;
use App\Models\User;
use App\Services\Backup\BackupService;
use Illuminate\Encryption\Encrypter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/*
 * Sauvegarde et restauration : base (colonnes chiffrées comprises) et mandats, sauvegarde chiffrée par
 * BACKUP_KEY, APP_KEY jamais écrite dedans.
 */

beforeEach(function () {
    Storage::fake('local');
    config(['backup.key' => 'base64:'.base64_encode(str_repeat('b', 32)), 'backup.keep' => 3]);
});

/** Données réalistes : un agent, un usager sous mandat (fichier), une demande dont la lettre est chiffrée. */
function backupFixture(): array
{
    $agent = User::factory()->create(['email' => 'agent@asso-exemple.test', 'email_verified_at' => now()]);
    $beneficiary = Beneficiary::factory()->for($agent)->create(['first_name' => 'Nadia', 'last_name' => 'Benali']);
    $mandate = Mandate::store($beneficiary, UploadedFile::fake()->createWithContent('mandat.pdf', "%PDF-1.4\nmandat Nadia\n%%EOF\n"),
        now()->subDay()->toDateString(), now()->addYear()->toDateString());
    $request = ErasureRequest::factory()->for($agent)->status(RequestStatus::Draft)
        ->create(['beneficiary_id' => $beneficiary->id, 'body' => 'Lettre au nom de Nadia Benali']);

    return [$agent, $beneficiary, $mandate, $request];
}

function latestBackup(): string
{
    return (string) collect(Storage::disk('local')->files('backups'))->sort()->last();
}

it('[D2.a] backup:run écrit une sauvegarde chiffrée : ni nom, ni adresse, ni lettre lisibles dedans', function () {
    backupFixture();

    $this->artisan('backup:run')->expectsOutputToContain('Sauvegarde écrite')->assertSuccessful();

    $content = (string) Storage::disk('local')->get(latestBackup());
    foreach (['Nadia', 'Benali', 'agent@asso-exemple.test', 'mandat Nadia', 'erasure_requests'] as $clear) {
        expect(str_contains($content, $clear))->toBeFalse("« {$clear} » lisible dans la sauvegarde");
    }
    // Sans la bonne BACKUP_KEY, elle ne se relit pas.
    expect(fn () => (new Encrypter(str_repeat('x', 32), 'aes-256-gcm'))->decryptString($content))->toThrow(Exception::class);
})->group('D2.a');

it('[D2.a] backup:restore remet la base et les mandats après effacement, lettre chiffrée relisible', function () {
    [$agent, $beneficiary, $mandate, $request] = backupFixture();
    $mandateBytes = Storage::disk('local')->get($mandate->path);
    $this->artisan('backup:run')->assertSuccessful();

    // Sinistre : données supprimées, fichier du mandat perdu, et une demande parasite ajoutée.
    ErasureRequest::query()->delete();
    $beneficiary->delete();
    Storage::disk('local')->deleteDirectory('mandates');
    ErasureRequest::factory()->create(['body' => 'Créée après la sauvegarde']);

    $this->artisan('backup:restore', ['--force' => true])->expectsOutputToContain('Restauré depuis')->assertSuccessful();

    $restored = ErasureRequest::sole();
    expect($restored->id)->toBe($request->id)
        ->and($restored->body)->toBe('Lettre au nom de Nadia Benali')
        ->and(DB::table('erasure_requests')->value('body'))->not->toContain('Nadia')
        ->and(Beneficiary::sole()->first_name)->toBe('Nadia')
        ->and(Storage::disk('local')->get(Mandate::sole()->path))->toBe($mandateBytes)
        ->and(User::where('email', 'agent@asso-exemple.test')->exists())->toBeTrue();
})->group('D2.a');

it('[D2.a] garde seulement les BACKUP_KEEP sauvegardes les plus récentes', function () {
    foreach (range(1, 5) as $i) {
        $this->travel(1)->minutes();
        $this->artisan('backup:run')->assertSuccessful();
    }

    $files = collect(Storage::disk('local')->files('backups'))->sort()->values();
    expect($files)->toHaveCount(3)
        ->and($files->first())->toContain(now()->subMinutes(2)->format('Ymd-Hi'));
})->group('D2.a');

it('[D2.a] backup:restore demande confirmation et ne touche à rien si on refuse', function () {
    backupFixture();
    $this->artisan('backup:run')->assertSuccessful();
    ErasureRequest::query()->delete();

    $this->artisan('backup:restore')
        ->expectsConfirmation('Remplacer TOUTES les données de l\'instance par la sauvegarde '.latestBackup().' ?', 'no')
        ->assertFailed();

    expect(ErasureRequest::count())->toBe(0);
})->group('D2.a');

it('[D2.b] APP_KEY n\'est jamais écrite dans la sauvegarde, et elle est rappelée à chaque sauvegarde', function () {
    backupFixture();

    $this->artisan('backup:run')->expectsOutputToContain('APP_KEY et BACKUP_KEY ne sont pas dans la sauvegarde')->assertSuccessful();

    $encrypter = new Encrypter(str_repeat('b', 32), 'aes-256-gcm');
    $plain = (string) gzdecode($encrypter->decryptString((string) Storage::disk('local')->get(latestBackup())));
    $appKey = (string) config('app.key');
    expect(str_contains($plain, $appKey))->toBeFalse()
        ->and(str_contains($plain, (string) base64_decode(substr($appKey, 7))))->toBeFalse()
        ->and(str_contains($plain, (string) config('backup.key')))->toBeFalse();
})->group('D2.b');

it('[D2.b] refuse de restaurer avec une autre APP_KEY : les données chiffrées seraient illisibles', function () {
    backupFixture();
    $this->artisan('backup:run')->assertSuccessful();
    ErasureRequest::query()->delete();

    $original = Crypt::getFacadeRoot();
    Crypt::swap(new Encrypter(str_repeat('z', 32), 'aes-256-cbc'));
    try {
        $this->artisan('backup:restore', ['--force' => true])
            ->expectsOutputToContain('APP_KEY de cette instance différente')
            ->assertFailed();
    } finally {
        Crypt::swap($original);
    }

    expect(ErasureRequest::count())->toBe(0);
})->group('D2.b');

it('[D2.b] sans BACKUP_KEY valide, ni sauvegarde ni restauration', function () {
    backupFixture();
    config(['backup.key' => null]);

    $this->artisan('backup:run')->expectsOutputToContain('BACKUP_KEY absente ou invalide')->assertFailed();
    expect(Storage::disk('local')->files('backups'))->toBe([]);

    config(['backup.key' => 'base64:'.base64_encode(str_repeat('b', 32))]);
    $this->artisan('backup:run')->assertSuccessful();
    config(['backup.key' => 'base64:'.base64_encode(str_repeat('c', 32))]);
    $this->artisan('backup:restore', ['--force' => true])->expectsOutputToContain('BACKUP_KEY différente')->assertFailed();
})->group('D2.b');

it('[D2.b] refuse une sauvegarde d\'un autre schéma (migrations différentes)', function () {
    $content = app(BackupService::class)->dump();
    DB::table('migrations')->insert(['migration' => '2099_01_01_000000_future', 'batch' => 99]);

    expect(fn () => app(BackupService::class)->restore($content))->toThrow(RuntimeException::class, 'Schéma différent');
})->group('D2.b');
