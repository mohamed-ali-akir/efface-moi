#!/usr/bin/env bash
# Sauvegarde puis restauration sur une VRAIE base (celle des variables DB_*, MySQL en CI) : données créées,
# sauvegarde, base vidée (migrate:fresh), restauration, puis lecture d'une colonne chiffrée.
#
# ATTENTION : il commence par "migrate:fresh", qui VIDE la base. Jamais sur une base de production.
#   cd backend && bash tests/backup-roundtrip.sh
set -euo pipefail

cd "$(dirname "$0")/.."

# Clé de sauvegarde jetable, propre à ce test.
export BACKUP_KEY="base64:$(php -r 'echo base64_encode(random_bytes(32));')"
export BACKUP_DIRECTORY="backups-roundtrip-$$"

check() {
    local output
    output=$(php artisan tinker --execute="$2" | tr -d '\r')
    if ! grep -qx 'OK' <<<"$output"; then
        echo "$output" >&2
        echo "✗ $1" >&2
        exit 1
    fi
    echo "✓ $1"
}

echo "→ Base neuve avec les données de démonstration (lettres chiffrées en base)"
php artisan migrate:fresh --force
php artisan demo:reset --force

ROWS_BEFORE=$(php artisan tinker --execute='echo DB::table("erasure_requests")->count();' | tr -d '\r' | tail -1)
check "avant : des demandes existent et leur lettre est chiffrée en base" '
    $raw = DB::table("erasure_requests")->orderBy("id")->value("body");
    $model = App\Models\ErasureRequest::orderBy("id")->first();
    echo ($model !== null && ! str_contains($raw, "Camille") && str_contains($model->body, "Camille")) ? "OK" : "ECHEC";
'

echo "→ Sauvegarde"
php artisan backup:run

echo "→ Sinistre : base vidée"
php artisan migrate:fresh --force
check "la base est vide" 'echo App\Models\ErasureRequest::count() === 0 && App\Models\User::count() === 0 ? "OK" : "ECHEC";'

echo "→ Restauration"
php artisan backup:restore --force

check "après : autant de demandes qu'avant ($ROWS_BEFORE)" "echo App\\Models\\ErasureRequest::count() === ${ROWS_BEFORE} ? 'OK' : 'ECHEC';"
check "après : la colonne chiffrée se relit avec APP_KEY et reste chiffrée en base" '
    $raw = DB::table("erasure_requests")->orderBy("id")->value("body");
    $model = App\Models\ErasureRequest::orderBy("id")->first();
    echo (! str_contains($raw, "Camille") && str_contains($model->body, "Camille")) ? "OK" : "ECHEC";
'

php artisan tinker --execute="Storage::disk('local')->deleteDirectory('${BACKUP_DIRECTORY}');" >/dev/null
echo "✓ Sauvegarde et restauration vérifiées"
