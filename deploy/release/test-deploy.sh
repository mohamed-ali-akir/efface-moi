#!/usr/bin/env bash
# Banc du déploiement par versions (deploy-release.sh, rollback.sh), dans un dossier temporaire, sans serveur :
# php et composer sont remplacés par des doublures qui journalisent chaque appel (et la version servie à ce
# moment-là) et peuvent échouer sur demande.
#
#   bash deploy/release/test-deploy.sh <a|b|c|d|e>
#
#   a : deux versions installées dans releases/, current désigne la dernière, .env et storage partagés
#   b : les migrations tournent dans la nouvelle version AVANT la bascule (l'ancienne est encore servie)
#   c : échec des migrations ou de composer : la nouvelle version est supprimée, l'ancienne reste servie
#   d : rollback.sh resert la version précédente ; refus s'il n'y en a pas
#   e : distinct de la démo : refus si le .env active APP_DEMO, et jamais de demo:reset
set -euo pipefail

CLAUSE="${1:?usage : test-deploy.sh <a|b|c|d|e>}"
HERE="$(cd "$(dirname "$0")" && pwd)"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

export DEPLOY_ROOT="$WORK/instance"
LOG="$WORK/calls.log"
export LOG DEPLOY_ROOT

# Doublures de php et composer.
mkdir -p "$WORK/bin"
cat > "$WORK/bin/fake-php" <<'EOF'
#!/usr/bin/env bash
# Journalise : dossier de la version, commande, version servie à cet instant.
served="$(readlink "$DEPLOY_ROOT/current" 2>/dev/null || echo none)"
echo "php $(basename "$(pwd -P)") $* served=$served" >> "$LOG"
[ "${FAIL_ON:-}" != "php $2" ] || { echo "échec simulé de php $2" >&2; exit 1; }
EOF
cat > "$WORK/bin/fake-composer" <<'EOF'
#!/usr/bin/env bash
echo "composer $(basename "$(pwd -P)") $*" >> "$LOG"
[ "${FAIL_ON:-}" != "composer" ] || { echo "échec simulé de composer" >&2; exit 1; }
EOF
chmod +x "$WORK/bin/fake-php" "$WORK/bin/fake-composer"
export PHP_BIN="$WORK/bin/fake-php" COMPOSER_BIN="$WORK/bin/fake-composer"

# Archives de deux (trois) versions : un artisan et un marqueur de version dans public/.
build() {
  local v="$1" dir="$WORK/build-$1"
  mkdir -p "$dir/public" "$dir/storage/logs"
  echo "#!/usr/bin/env php" > "$dir/artisan"
  echo "version $v" > "$dir/public/VERSION"
  echo "ne doit pas survivre" > "$dir/storage/logs/build.log"
  tar -czf "$WORK/$v.tar.gz" -C "$dir" .
}
build v1; build v2; build v3

mkdir -p "$DEPLOY_ROOT/shared"
printf 'APP_ENV=production\nAPP_MODE=structure\nAPP_DEMO=false\n' > "$DEPLOY_ROOT/shared/.env"

served() { cat "$DEPLOY_ROOT/current/public/VERSION"; }
ok() { echo "✓ $1"; }
ko() { echo "✗ $1" >&2; exit 1; }

deploy() { bash "$HERE/deploy-release.sh" "$WORK/$1.tar.gz" "$1"; }

deploy v1 > /dev/null
deploy v2 > /dev/null

case "$CLAUSE" in
  a)
    [ -d "$DEPLOY_ROOT/releases/v1" ] && [ -d "$DEPLOY_ROOT/releases/v2" ] || ko "releases/v1 et releases/v2 attendus"
    [ "$(readlink "$DEPLOY_ROOT/current")" = "releases/v2" ] || ko "current doit désigner releases/v2"
    [ "$(served)" = "version v2" ] || ko "la version servie doit être v2"
    [ "$(readlink "$DEPLOY_ROOT/releases/v2/.env")" = "$DEPLOY_ROOT/shared/.env" ] || ko ".env doit être celui de shared/"
    [ "$(readlink "$DEPLOY_ROOT/releases/v2/storage")" = "$DEPLOY_ROOT/shared/storage" ] || ko "storage doit être celui de shared/"
    [ ! -e "$DEPLOY_ROOT/shared/storage/logs/build.log" ] || ko "le storage de l'archive ne doit pas remplacer celui de shared/"
    [ ! -e "$DEPLOY_ROOT/current.tmp" ] || ko "lien temporaire resté en place"
    # DEPLOY_ROOT relatif (lancé depuis le dossier parent) : les liens restent valables.
    (cd "$WORK" && DEPLOY_ROOT=instance bash "$HERE/deploy-release.sh" "$WORK/v3.tar.gz" v3 > /dev/null)
    [ -f "$DEPLOY_ROOT/releases/v3/.env" ] || ko "DEPLOY_ROOT relatif : le lien .env de v3 est cassé"
    [ -d "$DEPLOY_ROOT/current/storage" ] && [ "$(served)" = "version v3" ] || ko "DEPLOY_ROOT relatif : storage ou bascule cassés"
    ok "deux versions dans releases/, current sur la dernière, .env et storage partagés (aussi avec un DEPLOY_ROOT relatif)"
    ;;
  b)
    grep -q "^php v2 artisan migrate --force served=releases/v1$" "$LOG" || ko "migrate de v2 attendu pendant que v1 est servie : $(grep migrate "$LOG")"
    grep -q "^php v2 artisan optimize served=releases/v1$" "$LOG" || ko "caches de v2 attendus avant la bascule"
    grep -q "^php v2 artisan queue:restart served=releases/v2$" "$LOG" || ko "queue:restart attendu après la bascule"
    m=$(grep -n "php v2 artisan migrate" "$LOG" | cut -d: -f1); r=$(grep -n "php v2 artisan queue:restart" "$LOG" | cut -d: -f1)
    [ "$m" -lt "$r" ] || ko "migrations après la bascule"
    ok "migrations et caches de la nouvelle version avant la bascule, workers relancés après"
    ;;
  c)
    for fail in "php migrate" "composer"; do
      rm -rf "$DEPLOY_ROOT/releases/v3"
      if FAIL_ON="$fail" deploy v3 > /dev/null 2> "$WORK/err"; then ko "le déploiement de v3 aurait dû échouer ($fail)"; fi
      [ "$(served)" = "version v2" ] || ko "v2 doit rester servie après l'échec ($fail)"
      [ ! -e "$DEPLOY_ROOT/releases/v3" ] || ko "releases/v3 doit être supprimée après l'échec ($fail)"
      grep -q "releases/v2 reste servi tel quel" "$WORK/err" || ko "message d'échec attendu ($fail)"
    done
    deploy v3 > /dev/null
    [ "$(served)" = "version v3" ] || ko "v3 doit passer une fois l'erreur corrigée"
    ok "échec de composer ou des migrations : nouvelle version supprimée, ancienne servie"
    ;;
  d)
    bash "$HERE/rollback.sh" > /dev/null
    [ "$(served)" = "version v1" ] || ko "rollback.sh doit resservir v1"
    grep -q "^php v1 artisan optimize served=releases/v1$" "$LOG" || ko "caches reconstruits après le retour arrière"
    if bash "$HERE/rollback.sh" > /dev/null 2>&1; then ko "aucune version avant v1 : rollback.sh doit refuser"; fi
    [ "$(served)" = "version v1" ] || ko "un refus ne doit rien changer"
    bash "$HERE/rollback.sh" v2 > /dev/null
    [ "$(served)" = "version v2" ] || ko "rollback.sh v2 doit resservir v2"
    ok "retour arrière vers la version précédente, refus s'il n'y en a pas"
    ;;
  e)
    ! grep -q "demo:reset" "$LOG" || ko "demo:reset ne doit jamais être lancé"
    printf 'APP_ENV=production\nAPP_DEMO=true\n' > "$DEPLOY_ROOT/shared/.env"
    if deploy v3 > /dev/null 2> "$WORK/err"; then ko "APP_DEMO=true doit être refusé"; fi
    grep -q "pas la démo" "$WORK/err" || ko "message attendu pour APP_DEMO"
    [ "$(served)" = "version v2" ] && [ ! -e "$DEPLOY_ROOT/releases/v3" ] || ko "refus sans effet attendu"
    ! grep -v "^[[:space:]]*#" "$HERE/deploy-release.sh" | grep -Eq "demo:reset|alwaysdata/deploy.sh" || ko "le script de structure ne doit rien lancer de la démo"
    ok "instance de structure seulement : démo refusée, aucun demo:reset"
    ;;
  *) ko "clause inconnue : $CLAUSE" ;;
esac
