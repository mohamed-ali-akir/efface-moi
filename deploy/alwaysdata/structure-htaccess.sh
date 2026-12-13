#!/usr/bin/env bash
# .htaccess d'une instance de STRUCTURE sur alwaysdata : celui de la démo (aiguillage /api vers Laravel, le reste vers
# React, en-têtes de sécurité), servi à la racine du site (current/public) au lieu de /efface-moi/.
#   bash deploy/alwaysdata/structure-htaccess.sh [chemin de base, « / » par défaut] > public/.htaccess
set -euo pipefail
BASE="${1:-/}"
case "$BASE" in
  /) ;;
  /*/) case "$BASE" in *[!A-Za-z0-9._/-]*) echo "Chemin de base invalide : $BASE" >&2; exit 1 ;; esac ;;
  *) echo "Chemin de base invalide (/ ou /dossier/) : $BASE" >&2; exit 1 ;;
esac
HERE="$(cd "$(dirname "$0")" && pwd)"
grep -q '^    RewriteBase /efface-moi/$' "$HERE/.htaccess" || { echo "RewriteBase de la démo introuvable dans $HERE/.htaccess" >&2; exit 1; }
echo "# Instance de structure sur alwaysdata : généré par structure-htaccess.sh depuis le .htaccess de la démo."
sed -e "s#^    RewriteBase /efface-moi/\$#    RewriteBase $BASE#" "$HERE/.htaccess"
