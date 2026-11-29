#!/usr/bin/env bash
# Mise à jour de l'application sur le serveur (à lancer depuis la racine du dépôt, par l'utilisateur www-data
# ou un utilisateur de déploiement qui a les droits sur le dossier) :
#   bash deploy/deploy.sh
set -euo pipefail

cd "$(dirname "$0")/.."

# Si une étape échoue après "artisan down", le script s'arrête (set -e) et l'API reste en maintenance.
# On ne relance PAS "artisan up" tout seul : après une migration à moitié passée, rouvrir le site
# avec un code et une base qui ne vont plus ensemble serait pire. On dit quoi faire.
trap 'echo "✗ Échec du déploiement (ligne $LINENO). L'"'"'API est peut-être encore en maintenance : corrigez puis relancez ce script, ou rouvrez avec « cd backend && php artisan up »." >&2' ERR

echo "→ Récupération du code"
git pull --ff-only

echo "→ Backend"
cd backend
php artisan down --retry=30                 # page de maintenance pendant la mise à jour
composer install --no-dev --optimize-autoloader --no-interaction
php artisan migrate --force                 # --force : obligatoire en production
php artisan config:cache                    # met en cache la configuration (plus rapide)
php artisan route:cache
php artisan view:cache
cd ..

# Le front est construit AVANT "artisan up" : à la réouverture, le nouveau front parle déjà
# à la nouvelle API (sinon l'ancien front appelle la nouvelle API pendant tout le build).
echo "→ Frontend"
cd frontend
npm ci
npm run build                               # Nginx sert frontend/dist
cd ..

echo "→ Réouverture"
cd backend
php artisan queue:restart                   # le worker relira le nouveau code après son job en cours
php artisan up
cd ..

echo "✓ Déploiement terminé"
