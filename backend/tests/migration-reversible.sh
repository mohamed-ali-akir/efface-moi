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
URLS=database/migrations/2026_12_11_000005_encrypt_urls.php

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

check "avant : URL des demandes chiffrées, empreinte remplie" '
    $raw = DB::table("erasure_requests")->orderBy("id")->first();
    $model = App\Models\ErasureRequest::orderBy("id")->first();
    echo (! str_starts_with($raw->url, "http") && str_starts_with($model->url, "http") && strlen((string) $raw->url_hash) === 64) ? "OK" : "ECHEC";
'

echo "→ Retour en arrière des trois migrations de chiffrement (URL, données, largeur des colonnes)"
php artisan migrate:rollback --force --path="$URLS" --path="$ENCRYPT" --path="$WIDEN"

check "après le retour en arrière : URL en clair, plus d empreinte" '
    $urls = DB::table("erasure_requests")->pluck("url");
    echo ($urls->isNotEmpty() && $urls->every(fn ($u) => str_starts_with($u, "http")) && ! Schema::hasColumn("erasure_requests", "url_hash")) ? "OK" : "ECHEC";
'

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

check "après la migration : URL de nouveau chiffrées, lisibles par l application" '
    $requests = App\Models\ErasureRequest::all();
    $raw = DB::table("erasure_requests")->pluck("url");
    echo ($requests->every(fn ($r) => str_starts_with($r->url, "http")) && $raw->every(fn ($u) => ! str_starts_with($u, "http"))) ? "OK" : "ECHEC";
'

echo "✓ Migrations de chiffrement réversibles"
