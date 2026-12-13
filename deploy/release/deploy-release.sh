#!/usr/bin/env bash
# Installe une version de l'application d'une STRUCTURE sur le serveur, sans couper le service :
#
#   DEPLOY_ROOT=~/efface-moi bash deploy-release.sh <archive.tar.gz> [identifiant]
#
# Disposition (créée au premier passage) :
#   $DEPLOY_ROOT/releases/<identifiant>/   une version complète (backend avec public/ et le front construit)
#   $DEPLOY_ROOT/shared/.env               configuration de l'instance, commune à toutes les versions
#   $DEPLOY_ROOT/shared/storage/           fichiers (mandats chiffrés, sauvegardes, journaux)
#   $DEPLOY_ROOT/current -> releases/<id>  version servie (le site web pointe sur current/public)
#
# Ordre : décompression, liens vers shared/, dépendances, migrations, caches, PUIS bascule de current en une seule
# opération (rename atomique). Toute erreur avant la bascule supprime la nouvelle version et laisse l'ancienne
# servie, inchangée. Retour arrière : rollback.sh. Ce script n'est PAS celui de la démo (deploy/alwaysdata/deploy.sh) :
# il refuse une instance dont le .env active la démo.
#
# PHP_BIN et COMPOSER_BIN : commandes php et composer du serveur (par défaut « php » et « composer »).
# KEEP_RELEASES : nombre de versions gardées pour le retour arrière (5 par défaut).
set -euo pipefail

ARCHIVE="${1:?usage : deploy-release.sh <archive.tar.gz> [identifiant]}"
RELEASE_ID="${2:-$(date -u +%Y%m%d%H%M%S)}"
DEPLOY_ROOT="${DEPLOY_ROOT:?DEPLOY_ROOT manquant : dossier de cette instance sur le serveur}"
# Chemin absolu : les liens .env et storage des versions doivent rester valables quel que soit le dossier courant.
mkdir -p "$DEPLOY_ROOT"
DEPLOY_ROOT="$(cd "$DEPLOY_ROOT" && pwd -P)"
PHP_BIN="${PHP_BIN:-php}"
COMPOSER_BIN="${COMPOSER_BIN:-composer}"
KEEP_RELEASES="${KEEP_RELEASES:-5}"

case "$RELEASE_ID" in
  ''|*[!A-Za-z0-9._-]*) echo "✗ Identifiant de version invalide : « $RELEASE_ID »" >&2; exit 1 ;;
esac
[ -f "$ARCHIVE" ] || { echo "✗ Archive introuvable : $ARCHIVE" >&2; exit 1; }

RELEASES="$DEPLOY_ROOT/releases"
SHARED="$DEPLOY_ROOT/shared"
NEW="$RELEASES/$RELEASE_ID"

mkdir -p "$RELEASES" "$SHARED/storage"
[ -f "$SHARED/.env" ] || { echo "✗ $SHARED/.env absent : créez-le (php artisan structure:install --env-file=…) avant le premier déploiement." >&2; exit 1; }
if grep -Eiq '^[[:space:]]*APP_DEMO[[:space:]]*=[[:space:]]*"?(true|1|on|yes)"?[[:space:]]*$' "$SHARED/.env"; then
  echo "✗ APP_DEMO est activé dans $SHARED/.env : ce script déploie une instance de structure, pas la démo." >&2
  exit 1
fi
[ ! -e "$NEW" ] || { echo "✗ La version $RELEASE_ID existe déjà." >&2; exit 1; }

PREVIOUS=""
[ -L "$DEPLOY_ROOT/current" ] && PREVIOUS="$(readlink "$DEPLOY_ROOT/current")"

switched=0
cleanup_failed_release() {
  local status=$?
  if [ "$switched" = 0 ]; then
    rm -rf "$NEW"
    echo "✗ Échec avant la bascule (code $status) : la version $RELEASE_ID est supprimée, ${PREVIOUS:-rien} reste servi tel quel." >&2
  fi
  exit "$status"
}
trap cleanup_failed_release ERR

echo "→ 1/5 Décompression de la version $RELEASE_ID"
mkdir -p "$NEW"
tar -xzf "$ARCHIVE" -C "$NEW"
[ -f "$NEW/artisan" ] || { echo "✗ L'archive ne contient pas l'application (artisan absent)." >&2; false; }

echo "→ 2/5 Configuration et fichiers partagés"
rm -rf "$NEW/storage" "$NEW/.env"
ln -s "$SHARED/.env" "$NEW/.env"
ln -s "$SHARED/storage" "$NEW/storage"
mkdir -p "$SHARED/storage/app/private" "$SHARED/storage/framework/cache" "$SHARED/storage/framework/sessions" \
  "$SHARED/storage/framework/views" "$SHARED/storage/logs"

echo "→ 3/5 Dépendances"
(cd "$NEW" && $COMPOSER_BIN install --no-dev --optimize-autoloader --no-interaction --no-progress)

echo "→ 4/5 Migrations (avant la bascule : l'ancienne version est encore servie) et caches"
(cd "$NEW" && $PHP_BIN artisan migrate --force)
(cd "$NEW" && $PHP_BIN artisan optimize)

echo "→ 5/5 Bascule de current vers $RELEASE_ID"
# Lien temporaire puis rename : current désigne toujours une version complète, jamais rien.
ln -sfn "releases/$RELEASE_ID" "$DEPLOY_ROOT/current.tmp"
mv -Tf "$DEPLOY_ROOT/current.tmp" "$DEPLOY_ROOT/current"
switched=1
trap - ERR

# Le worker relit le nouveau code après son job en cours (sans bloquer : la bascule est faite).
(cd "$DEPLOY_ROOT/current" && $PHP_BIN artisan queue:restart) || echo "⚠ queue:restart a échoué : redémarrez les workers." >&2

# Ménage : on garde les KEEP_RELEASES plus récentes (jamais celle servie).
ls -1 "$RELEASES" | sort | head -n "-$KEEP_RELEASES" | while read -r old; do
  [ "releases/$old" = "$(readlink "$DEPLOY_ROOT/current")" ] || rm -rf "${RELEASES:?}/$old"
done

echo "✓ Version $RELEASE_ID servie (précédente : ${PREVIOUS:-aucune}). Retour arrière : bash rollback.sh"
