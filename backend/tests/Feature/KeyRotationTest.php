<?php

use App\Console\Commands\ReencryptCommand;
use App\Enums\FindingSource;
use App\Enums\ScanTrigger;
use App\Models\Beneficiary;
use App\Models\ErasureRequest;
use App\Models\Mandate;
use App\Models\User;
use App\Services\Web\UrlNormalizer;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Encryption\Encrypter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/*
 * Chiffrement complet au repos (URL des demandes et des résultats, mandats) et rotation de la clé :
 * APP_PREVIOUS_KEYS garde l'ancienne clé en lecture, security:reencrypt réécrit tout sous la nouvelle.
 * Les valeurs sont lues brutes (DB::table, disque), sans passer par les modèles.
 */

const OLD_KEY = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
const NEW_KEY = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

/** Installe la clé courante (et les anciennes) comme le ferait le .env, pour le cast « encrypted » et Crypt. */
function useKeys(string $key, array $previous = []): void
{
    config(['app.key' => 'base64:'.base64_encode($key),
        'app.previous_keys' => array_map(fn ($k) => 'base64:'.base64_encode($k), $previous)]);
    app()->forgetInstance('encrypter');
    Crypt::clearResolvedInstance('encrypter');
    ErasureRequest::encryptUsing(null);
}

function decryptsWith(string $key, string $value): bool
{
    try {
        (new Encrypter($key, 'aes-256-cbc'))->decryptString($value);

        return true;
    } catch (DecryptException) {
        return false;
    }
}

/** Une demande, un résultat du scanner et un mandat, écrits sous la clé courante. */
function rotationFixture(): array
{
    $agent = User::factory()->create(['name' => 'Agent Rotation', 'email_verified_at' => now()]);
    $beneficiary = Beneficiary::factory()->for($agent)->create(['first_name' => 'Nadia']);
    $mandate = Mandate::store($beneficiary, UploadedFile::fake()->createWithContent('mandat.pdf', "%PDF-1.4\nmandat Nadia\n%%EOF\n"),
        now()->subDay()->toDateString(), now()->addYear()->toDateString());
    $request = ErasureRequest::factory()->for($agent)->create(['url' => 'https://annuaire.exemple/profil/nadia-benali', 'body' => 'Lettre de Nadia']);
    $scan = $agent->scans()->create(['trigger' => ScanTrigger::Manual]);
    $finding = $agent->findings()->create([
        'scan_id' => $scan->id, 'subject' => 'self', 'source' => FindingSource::WebSearch,
        'url' => 'https://forum.exemple/u/nadia-benali', 'url_hash' => app(UrlNormalizer::class)->hash('https://forum.exemple/u/nadia-benali'),
        'domain' => 'forum.exemple', 'title' => 'Profil de Nadia', 'snippet' => 'Nadia Benali', 'meta' => [], 'matched' => [], 'confidence' => 50,
        'first_seen_at' => now(), 'last_seen_at' => now(),
    ]);

    return [$agent, $mandate, $request, $finding];
}

it('[C5.a] l\'URL d\'une demande et d\'un résultat est chiffrée en base, son empreinte permet la recherche', function () {
    Storage::fake('local');
    [, , $request, $finding] = rotationFixture();

    $rawRequest = DB::table('erasure_requests')->where('id', $request->id)->first();
    $rawFinding = DB::table('findings')->where('id', $finding->id)->first();
    expect($rawRequest->url)->not->toContain('nadia')
        ->and(Crypt::decryptString($rawRequest->url))->toBe('https://annuaire.exemple/profil/nadia-benali')
        ->and($rawFinding->url)->not->toContain('nadia')
        ->and($request->fresh()->url)->toBe('https://annuaire.exemple/profil/nadia-benali')
        ->and($finding->fresh()->url)->toBe('https://forum.exemple/u/nadia-benali');

    // Recherche par empreinte, sans déchiffrer : même page écrite autrement (majuscules, barre finale, traceur, fragment).
    $hash = app(UrlNormalizer::class)->hash('HTTPS://Annuaire.Exemple/profil/nadia-benali/?utm_source=mail#haut');
    expect($rawRequest->url_hash)->toBe($hash)
        ->and(ErasureRequest::where('url_hash', $hash)->sole()->id)->toBe($request->id);

    // L'empreinte suit l'URL quand elle change.
    $request->update(['url' => 'https://annuaire.exemple/profil/autre']);
    expect($request->fresh()->url_hash)->toBe(app(UrlNormalizer::class)->hash('https://annuaire.exemple/profil/autre'));
})->group('C5.a');

it('[C5.a] la migration chiffre les URL déjà en base et sait revenir en arrière', function () {
    Storage::fake('local');
    [, , $request, $finding] = rotationFixture();
    $migration = require database_path('migrations/2026_12_11_000005_encrypt_urls.php');

    // État d'avant : URL en clair, pas d'empreinte.
    $migration->down();
    expect(DB::table('erasure_requests')->where('id', $request->id)->value('url'))->toBe('https://annuaire.exemple/profil/nadia-benali')
        ->and(DB::table('findings')->where('id', $finding->id)->value('url'))->toBe('https://forum.exemple/u/nadia-benali');

    $migration->up();
    $migration->up(); // rejouable : rien n'est chiffré deux fois
    $raw = DB::table('erasure_requests')->where('id', $request->id)->first();
    expect(Crypt::decryptString($raw->url))->toBe('https://annuaire.exemple/profil/nadia-benali')
        ->and($raw->url_hash)->toBe(app(UrlNormalizer::class)->hash('https://annuaire.exemple/profil/nadia-benali'))
        ->and(Crypt::decryptString(DB::table('findings')->where('id', $finding->id)->value('url')))->toBe('https://forum.exemple/u/nadia-benali');
})->group('C5.a');

it('[C5.b] le mandat est chiffré au repos : ni le PDF ni son nom ne se lisent sans la clé', function () {
    Storage::fake('local');
    [, $mandate] = rotationFixture();

    $stored = (string) Storage::disk('local')->get($mandate->path);
    expect($stored)->not->toContain('%PDF')->not->toContain('Nadia')
        ->and(DB::table('mandates')->where('id', $mandate->id)->value('original_name'))->not->toContain('mandat')
        ->and($mandate->fresh()->contents())->toContain('mandat Nadia');
})->group('C5.b');

it('[C5.c] après rotation, l\'ancienne clé reste lue, security:reencrypt réécrit tout sous la nouvelle', function () {
    Storage::fake('local');
    useKeys(OLD_KEY);
    [$agent, $mandate, $request, $finding] = rotationFixture();

    // Rotation : nouvelle APP_KEY, ancienne dans APP_PREVIOUS_KEYS. Tout se lit encore.
    useKeys(NEW_KEY, [OLD_KEY]);
    expect($request->fresh()->url)->toBe('https://annuaire.exemple/profil/nadia-benali')
        ->and($request->fresh()->body)->toBe('Lettre de Nadia');

    $this->artisan('security:reencrypt', ['--dry-run' => true])->expectsOutputToContain('À rechiffrer')->assertSuccessful();
    expect(decryptsWith(OLD_KEY, DB::table('erasure_requests')->where('id', $request->id)->value('body')))->toBeTrue();

    $this->artisan('security:reencrypt')->expectsOutputToContain('Tout est sous APP_KEY')->assertSuccessful();

    // Sans l'ancienne clé : toutes les données se lisent encore, et plus rien n'est sous l'ancienne.
    useKeys(NEW_KEY);
    expect($request->fresh()->url)->toBe('https://annuaire.exemple/profil/nadia-benali')
        ->and($request->fresh()->body)->toBe('Lettre de Nadia')
        ->and($finding->fresh()->url)->toBe('https://forum.exemple/u/nadia-benali')
        ->and($finding->fresh()->title)->toBe('Profil de Nadia')
        ->and($agent->fresh()->name)->toBe('Agent Rotation')
        ->and(Beneficiary::sole()->first_name)->toBe('Nadia')
        ->and($mandate->fresh()->original_name)->toBe('mandat.pdf')
        ->and($mandate->fresh()->contents())->toContain('mandat Nadia');
    foreach (ReencryptCommand::encryptedColumns() as $table => $columns) {
        foreach (DB::table($table)->get($columns) as $row) {
            foreach ($columns as $column) {
                if ($row->{$column} !== null) {
                    expect(decryptsWith(OLD_KEY, $row->{$column}))->toBeFalse("{$table}.{$column} encore sous l'ancienne clé");
                }
            }
        }
    }
    expect(decryptsWith(OLD_KEY, (string) Storage::disk('local')->get($mandate->path)))->toBeFalse();

    // Rejouable : une deuxième passe n'a plus rien à faire.
    $this->artisan('security:reencrypt')->expectsOutputToContain('Rechiffré : 0 ligne(s), 0 mandat(s)')->assertSuccessful();
})->group('C5.c');

it('[C5.c] une valeur illisible (clé perdue) fait échouer la commande sans rien abîmer', function () {
    Storage::fake('local');
    useKeys(OLD_KEY);
    [, , $request] = rotationFixture();
    $before = DB::table('erasure_requests')->where('id', $request->id)->value('body');

    useKeys(NEW_KEY); // ancienne clé oubliée dans APP_PREVIOUS_KEYS
    $this->artisan('security:reencrypt')->expectsOutputToContain('illisible')->assertFailed();

    expect(DB::table('erasure_requests')->where('id', $request->id)->value('body'))->toBe($before);
})->group('C5.c');

it('[C5.c] la commande couvre toutes les colonnes chiffrées des modèles, URL comprises', function () {
    $columns = ReencryptCommand::encryptedColumns();

    expect($columns['erasure_requests'])->toContain('url', 'body', 'subject', 'details')
        ->and($columns['findings'])->toContain('url', 'title', 'snippet', 'meta')
        ->and($columns['users'])->toContain('name')
        ->and($columns['google_accounts'])->toContain('refresh_token')
        ->and($columns['mandates'])->toContain('original_name')
        ->and($columns['beneficiaries'])->toContain('first_name', 'last_name')
        ->and($columns['request_events'])->toContain('payload');
})->group('C5.c');
