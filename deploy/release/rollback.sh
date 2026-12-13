#!/usr/bin/env bash
# Retour arrière : resert la version installée juste avant celle servie (ou celle donnée).
#
#   DEPLOY_ROOT=~/efface-moi bash rollback.sh [identifiant]
#
# Seul le code change : la base garde les migrations de la version retirée. Les migrations doivent donc rester
# compatibles avec la version précédente (ajouter une colonne, pas en retirer une encore lue) ; sinon,
# « php artisan migrate:rollback » depuis la version retirée AVANT ce script.
set -euo pipefail

DEPLOY_ROOT="${DEPLOY_ROOT:?DEPLOY_ROOT manquant : dossier de cette instance sur le serveur}"
# Chemin absolu : les liens .env et storage des versions doivent rester valables quel que soit le dossier courant.
mkdir -p "$DEPLOY_ROOT"
DEPLOY_ROOT="$(cd "$DEPLOY_ROOT" && pwd -P)"
PHP_BIN="${PHP_BIN:-php}"
RELEASES="$DEPLOY_ROOT/releases"

[ -L "$DEPLOY_ROOT/current" ] || { echo "✗ Aucune version servie ($DEPLOY_ROOT/current absent)." >&2; exit 1; }
CURRENT="$(basename "$(readlink "$DEPLOY_ROOT/current")")"

if [ -n "${1:-}" ]; then
  TARGET="$1"
else
  TARGET="$(ls -1 "$RELEASES" | sort | awk -v c="$CURRENT" '$0 < c' | tail -n 1)"
fi
[ -n "$TARGET" ] || { echo "✗ Aucune version antérieure à $CURRENT : retour arrière impossible." >&2; exit 1; }
[ "$TARGET" != "$CURRENT" ] || { echo "✗ $TARGET est déjà servie." >&2; exit 1; }
[ -f "$RELEASES/$TARGET/artisan" ] || { echo "✗ Version $TARGET introuvable ou incomplète." >&2; exit 1; }

ln -sfn "releases/$TARGET" "$DEPLOY_ROOT/current.tmp"
mv -Tf "$DEPLOY_ROOT/current.tmp" "$DEPLOY_ROOT/current"
(cd "$DEPLOY_ROOT/current" && $PHP_BIN artisan optimize && $PHP_BIN artisan queue:restart) \
  || echo "⚠ Caches ou workers à relancer à la main (php artisan optimize, queue:restart)." >&2

echo "✓ Retour arrière : $TARGET servie à la place de $CURRENT."
