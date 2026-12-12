#!/usr/bin/env bash
# Migrations sur une base existante (D5), sur une VRAIE base (celle des variables DB_*), avec des données.
#
#   rollback : toutes les migrations ajoutées depuis le commit de référence s'annulent puis se rejouent,
#              sans perdre les comptes, les demandes ni l'historique.
#   upgrade  : une base au schéma du commit de référence, remplie comme l'ancienne version l'écrivait
#              (URL en clair, nom et lettre chiffrés), monte jusqu'à HEAD ; tout se relit ensuite.
#
# Le commit de référence (21fd343, dernière version livrée avant la cible « structure ») doit être présent
# dans le dépôt : en CI, checkout avec fetch-depth: 0.
#
# ATTENTION : vide la base (migrate:fresh, db:wipe). Jamais sur une base de production.
#   cd backend && bash tests/migration-upgrade.sh rollback
#   cd backend && bash tests/migration-upgrade.sh upgrade
set -euo pipefail

cd "$(dirname "$0")/.."

REF=21fd343
PHP=${PHP:-php}
MODE=${1:?usage : migration-upgrade.sh rollback|upgrade}

# Migrations ajoutées depuis le commit de référence (noms sans .php), dans l'ordre d'exécution.
mapfile -t NEW < <(git diff --name-only --diff-filter=A "$REF" HEAD -- database/migrations | xargs -n1 basename | sed 's/\.php$//' | sort)
if [ "${#NEW[@]}" -eq 0 ]; then
    echo "✗ aucune migration ajoutée depuis $REF : le commit est-il présent (fetch-depth: 0) ?" >&2
    exit 1
fi
echo "→ ${#NEW[@]} migration(s) ajoutée(s) depuis $REF"

# Exécute un bout de PHP dans l'application ; le script s'arrête si la vérification échoue.
check() {
    local output
    output=$("$PHP" artisan tinker --execute="$2" | tr -d '\r')
    if ! grep -qx 'OK' <<<"$output"; then
        echo "$output" >&2
        echo "✗ $1" >&2
        exit 1
    fi
    echo "✓ $1"
}

# Nombre de lignes par table, en SQL brut (lisible quel que soit le schéma).
COUNTS='echo json_encode(collect(["users", "organizations", "erasure_requests", "request_events", "findings"])->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()]));'

counts() {
    "$PHP" artisan tinker --execute="$COUNTS" | tr -d '\r' | tail -1
}

if [ "$MODE" = rollback ]; then
    echo "→ Base neuve avec les données de démonstration"
    "$PHP" artisan migrate:fresh --force
    "$PHP" artisan demo:reset --force
    before=$(counts)
    echo "  lignes : $before"

    echo "→ Retour en arrière des ${#NEW[@]} migrations ajoutées depuis $REF"
    "$PHP" artisan migrate:rollback --force --step="${#NEW[@]}"

    check "après le retour en arrière : il ne reste que les migrations de $REF" "
        \$left = DB::table('migrations')->pluck('migration')->all();
        \$new = explode(',', '$(IFS=,; echo "${NEW[*]}")');
        echo (array_intersect(\$left, \$new) === [] && count(\$left) > 0) ? 'OK' : 'ECHEC';
    "
    after_rollback=$(counts)
    check "après le retour en arrière : aucune ligne perdue" "
        \$a = json_decode('$before', true); \$b = json_decode('$after_rollback', true);
        echo (\$a === \$b && \$a['erasure_requests'] > 0 && \$a['request_events'] > 0) ? 'OK' : 'ECHEC';
    "

    echo "→ Migrations rejouées"
    "$PHP" artisan migrate --force
    after=$(counts)
    check "après la migration : aucune ligne perdue, tout se relit" "
        \$a = json_decode('$before', true); \$b = json_decode('$after', true);
        \$user = App\Models\User::where('email', config('app.demo_email'))->first();
        \$requests = App\Models\ErasureRequest::with('events')->get();
        \$ok = \$requests->every(fn (\$r) => str_starts_with(\$r->url, 'http') && strlen((string) \$r->url_hash) === 64 && str_contains(\$r->body, 'Camille'));
        echo (\$a === \$b && \$user?->name === 'Camille Démo' && \$ok) ? 'OK' : 'ECHEC';
    "
    echo "✓ Migrations ajoutées depuis $REF réversibles avec des données"
    exit 0
fi

if [ "$MODE" != upgrade ]; then
    echo "✗ mode inconnu : $MODE" >&2
    exit 1
fi

OLD=$(mktemp -d)
trap 'rm -rf "$OLD"' EXIT
for f in $(git ls-tree --name-only "$REF" database/migrations/); do
    git show "$REF:backend/$f" > "$OLD/$(basename "$f")" 2>/dev/null || git show "$REF:$f" > "$OLD/$(basename "$f")"
done

echo "→ Base vidée puis montée au schéma de $REF ($(ls "$OLD" | wc -l) migrations)"
"$PHP" artisan db:wipe --force
"$PHP" artisan migrate --force --realpath --path="$OLD"

echo "→ Données écrites comme l'ancienne version (URL en clair ; nom, lettre et historique chiffrés)"
check "données de $REF insérées" "
    \$now = now();
    \$enc = fn (\$v) => Illuminate\Support\Facades\Crypt::encryptString(\$v);
    \$u1 = DB::table('users')->insertGetId(['name' => \$enc('Agent Un'), 'email' => 'un@exemple.test', 'password' => bcrypt('x'), 'email_verified_at' => \$now, 'created_at' => \$now, 'updated_at' => \$now]);
    \$u2 = DB::table('users')->insertGetId(['name' => \$enc('Agent Deux'), 'email' => 'deux@exemple.test', 'password' => bcrypt('x'), 'created_at' => \$now, 'updated_at' => \$now]);
    \$org = DB::table('organizations')->insertGetId(['name' => 'Annuaire Test', 'domain' => 'annuaire.test', 'category' => 'directory', 'privacy_email' => 'dpo@annuaire.test', 'created_at' => \$now, 'updated_at' => \$now]);
    foreach ([[\$u1, 'https://annuaire.test/fiche/1', 'sent'], [\$u1, 'https://annuaire.test/fiche/2', 'draft'], [\$u2, 'https://annuaire.test/p?id=3', 'overdue']] as [\$uid, \$url, \$status]) {
        \$rid = DB::table('erasure_requests')->insertGetId(['user_id' => \$uid, 'organization_id' => \$org, 'url' => \$url, 'data_types' => json_encode(['name']), 'legal_grounds' => json_encode(['17.1.a']), 'channel' => 'email', 'status' => \$status, 'subject' => \$enc('Objet '.\$url), 'body' => \$enc('Lettre pour '.\$url), 'kind' => 'erasure', 'sent_at' => \$now, 'due_at' => \$now->copy()->addMonth(), 'created_at' => \$now, 'updated_at' => \$now]);
        DB::table('request_events')->insert(['erasure_request_id' => \$rid, 'type' => 'created', 'payload' => \$enc(json_encode(['note' => 'ancienne note '.\$rid])), 'occurred_at' => \$now]);
    }
    DB::table('findings')->insert(['user_id' => \$u1, 'source' => 'searxng', 'url' => 'https://annuaire.test/fiche/9', 'url_hash' => hash('sha256', 'annuaire.test/fiche/9'), 'domain' => 'annuaire.test', 'matched' => json_encode(['name']), 'confidence' => 80, 'first_seen_at' => \$now, 'last_seen_at' => \$now, 'created_at' => \$now, 'updated_at' => \$now]);
    echo 'OK';
"
before=$(counts)
echo "  lignes : $before"

echo "→ Montée jusqu'à HEAD"
"$PHP" artisan migrate --force
after=$(counts)

check "après la montée : aucune ligne perdue" "
    \$a = json_decode('$before', true); \$b = json_decode('$after', true);
    echo (\$a === \$b && \$a['erasure_requests'] === 3) ? 'OK' : 'ECHEC';
"
check "après la montée : comptes et demandes relus par l'application" "
    \$names = App\Models\User::orderBy('id')->get()->pluck('name')->all();
    \$requests = App\Models\ErasureRequest::with('events')->orderBy('id')->get();
    \$urls = \$requests->pluck('url')->all();
    \$letters = \$requests->every(fn (\$r) => \$r->body === 'Lettre pour '.\$r->url && \$r->subject === 'Objet '.\$r->url);
    \$notes = \$requests->every(fn (\$r) => (\$r->events->first()?->payload['note'] ?? null) === 'ancienne note '.\$r->id);
    echo (\$names === ['Agent Un', 'Agent Deux'] && \$urls === ['https://annuaire.test/fiche/1', 'https://annuaire.test/fiche/2', 'https://annuaire.test/p?id=3'] && \$letters && \$notes) ? 'OK' : 'ECHEC';
"
check "après la montée : URL chiffrées en base, empreinte calculée, résultat du scanner relu" "
    \$raw = DB::table('erasure_requests')->get();
    \$finding = App\Models\Finding::first();
    \$encrypted = \$raw->every(fn (\$r) => ! str_starts_with(\$r->url, 'http') && strlen((string) \$r->url_hash) === 64);
    \$rawFinding = DB::table('findings')->value('url');
    echo (\$encrypted && \$finding->url === 'https://annuaire.test/fiche/9' && ! str_starts_with(\$rawFinding, 'http')) ? 'OK' : 'ECHEC';
"
echo "✓ Base au schéma de $REF montée jusqu'à HEAD sans perte"
