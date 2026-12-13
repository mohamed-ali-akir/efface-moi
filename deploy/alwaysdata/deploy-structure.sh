#!/usr/bin/env bash
# Déploie une nouvelle version de l'instance d'une STRUCTURE sur alwaysdata (offre payante), sans coupure :
#   SSH_TARGET=compte@ssh-compte.alwaysdata.net REMOTE_DIR=efface-moi bash deploy/alwaysdata/deploy-structure.sh
#
# Le front est construit sur ce PC, l'archive (backend + front dans public/) est envoyée, puis
# deploy/release/deploy-release.sh l'installe dans releases/ et bascule current après les migrations.
# Retour arrière : ssh "$SSH_TARGET" 'DEPLOY_ROOT=$HOME/efface-moi bash efface-moi/rollback.sh'
# Ce n'est PAS le déploiement de la démo (deploy/alwaysdata/deploy.sh), qui écrase un seul dossier.
# BASE_PATH (facultatif, « / » par défaut) : chemin du site s'il est servi dans un sous-dossier, par exemple /efface-moi/ ;
# le front est construit pour ce chemin et le .htaccess utilise le même (APP_URL du .env doit l'inclure aussi).
set -euo pipefail

SSH_TARGET="${SSH_TARGET:?SSH_TARGET manquant (compte@ssh-compte.alwaysdata.net)}"
REMOTE_DIR="${REMOTE_DIR:-efface-moi}"
BASE_PATH="${BASE_PATH:-/}"
case "$BASE_PATH" in /|/*/) ;; *) echo "BASE_PATH invalide (/ ou /dossier/) : $BASE_PATH" >&2; exit 1 ;; esac
case "$REMOTE_DIR" in ''|*[!A-Za-z0-9._/-]*) echo "REMOTE_DIR invalide : $REMOTE_DIR" >&2; exit 1 ;; esac

cd "$(dirname "$0")/../.."
if [ -n "$(git status --porcelain -- backend frontend deploy)" ]; then
  echo "Des modifications ne sont pas commitées : commitez-les avant de déployer." >&2
  exit 1
fi

RELEASE_ID="$(date -u +%Y%m%d%H%M%S)-$(git rev-parse --short HEAD)"
BUILD="$(mktemp -d)"
trap 'rm -rf "$BUILD"' EXIT

echo "1/3 Archive de la version $RELEASE_ID (dernier commit, front construit dans public/)"
mkdir -p "$BUILD/app"
git archive HEAD backend | tar -x -C "$BUILD"
# MSYS2_ARG_CONV_EXCL : sinon Git Bash transforme "/dossier/" en chemin Windows (comme deploy.sh).
(cd frontend && npm ci && MSYS2_ARG_CONV_EXCL="--base=" npm run build -- --base="$BASE_PATH" --outDir "$BUILD/dist" --emptyOutDir)
cp -r "$BUILD/backend/." "$BUILD/app/"
cp -r "$BUILD/dist/." "$BUILD/app/public/"
# Apache : /api vers Laravel, le reste vers React, en-têtes de sécurité (sans lui, une page React rechargée = 404).
bash deploy/alwaysdata/structure-htaccess.sh "$BASE_PATH" > "$BUILD/app/public/.htaccess"
tar -C "$BUILD/app" -czf "$BUILD/release.tar.gz" .

echo "2/3 Envoi sur $SSH_TARGET:$REMOTE_DIR"
ssh "$SSH_TARGET" "mkdir -p $REMOTE_DIR"
scp -q "$BUILD/release.tar.gz" deploy/release/deploy-release.sh deploy/release/rollback.sh "$SSH_TARGET:$REMOTE_DIR/"

echo "3/3 Installation et bascule sur le serveur"
ssh "$SSH_TARGET" "cd $REMOTE_DIR && DEPLOY_ROOT=\$PWD bash deploy-release.sh release.tar.gz $RELEASE_ID && rm -f release.tar.gz"
