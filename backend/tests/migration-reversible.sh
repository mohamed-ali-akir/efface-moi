#!/usr/bin/env bash
# Vérifie sur une VRAIE base (celle du .env ou des variables DB_*) que les migrations de chiffrement
# s'annulent et se rejouent avec des données, types de colonnes compris.
#
# Les tests Pest (EncryptionAtRestTest) vérifient déjà le contenu ligne par ligne, mais ils tournent dans
# une transaction : sur MySQL, un ALTER TABLE la validerait d'office. Ce script fait donc ce qu'eux ne
# peuvent pas faire : changer les types sur MySQL avec des lignes dedans. Il est lancé par la CI
# (job « Backend (Pest sur MySQL) ») et fonctionne aussi sur SQLite.
#
# ATTENTION : il commence par "migrate:fresh", qui VIDE la base. Jamais sur une base de production.
#   cd backend && bash tests/migration-reversible.sh
set -euo pipefail

cd "$(dirname "$0")/.."

ENCRYPT=database/migrations/2026_11_29_000003_encrypt_existing_personal_data.php
WIDEN=database/migrations/2026_11_29_000002_widen_columns_for_encryption.php

# Exécute un bout de PHP dans l'application ; le script s'arrête si la vérification échoue.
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

echo "→ Base neuve avec les données de démonstration (écrites chiffrées par l'application)"
php artisan migrate:fresh --force
php artisan demo:reset --force

check "avant : la lettre est chiffrée en base, lisible par l'application" '
    $raw = DB::table("erasure_requests")->orderBy("id")->value("body");
    $model = App\Models\ErasureRequest::orderBy("id")->first();
    echo (! str_contains($raw, "Camille") && str_contains($model->body, "Camille")) ? "OK" : "ECHEC";
'

echo "→ Retour en arrière des deux migrations de chiffrement"
php artisan migrate:rollback --force --path="$ENCRYPT" --path="$WIDEN"

check "après le retour en arrière : nom, lettre et historique de nouveau en clair" '
    $name = DB::table("users")->where("email", config("app.demo_email"))->value("name");
    $body = DB::table("erasure_requests")->orderBy("id")->value("body");
    $payloads = DB::table("request_events")->whereNotNull("payload")->pluck("payload");
    $json = $payloads->every(fn ($p) => is_array(json_decode($p, true)));
    echo ($name === "Camille Démo" && str_contains($body, "Camille") && $payloads->isNotEmpty() && $json) ? "OK" : "ECHEC";
'

echo "→ Migration rejouée"
php artisan migrate --force

check "après la migration : de nouveau chiffré, et rien n a été perdu" '
    $raw = DB::table("erasure_requests")->orderBy("id")->value("body");
    $user = App\Models\User::where("email", config("app.demo_email"))->first();
    $requests = App\Models\ErasureRequest::with("events")->get();
    $letters = $requests->every(fn ($r) => str_contains($r->body, "Camille") && $r->subject !== "");
    $notes = $requests->flatMap->events->contains(fn ($e) => ($e->payload["note"] ?? null) === "Fiche supprimée, confirmé par e-mail.");
    echo (! str_contains($raw, "Camille") && $user->name === "Camille Démo" && $requests->count() === 5 && $letters && $notes) ? "OK" : "ECHEC";
'

echo "✓ Migrations de chiffrement réversibles"
