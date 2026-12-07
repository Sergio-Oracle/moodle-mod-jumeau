#!/bin/bash
# Met à jour mod_jumeau sur un Moodle déjà équipé, en une commande, par SSH.
#
#   ./mettre-a-jour.sh root@hote [dossier-moodle] [--force]
#
# - Connexion : clé SSH, ou mot de passe dans la variable SSHPASS (outil sshpass).
#   Le mot de passe n'est jamais écrit dans un fichier par ce script.
# - dossier-moodle : /var/www/html/moodle par défaut (Moodle 4.5 à 5.x, avec ou sans « public/»).
# - --force : réinstalle même si la version en place est la même ou plus récente.
#
# Étapes : construire l'archive, comparer les versions, sauvegarder l'ancien dossier dans /root,
# remplacer les fichiers, lancer la mise à niveau de Moodle, vider les caches, contrôler la version en base.
set -euo pipefail
cd "$(dirname "$0")"

HOTE="" ; MOODLE="/var/www/html/moodle" ; FORCE=0
for a in "$@"; do
  case "$a" in
    --force) FORCE=1 ;;
    -h|--help) sed -n '2,13p' "$0"; exit 0 ;;
    /*) MOODLE="$a" ;;
    *) HOTE="$a" ;;
  esac
done
[ -n "$HOTE" ] || { echo "Usage : $0 root@hote [dossier-moodle] [--force]" >&2; exit 2; }

PRE=()
if [ -n "${SSHPASS:-}" ]; then
  command -v sshpass >/dev/null || { echo "sshpass est nécessaire avec SSHPASS." >&2; exit 2; }
  PRE=(sshpass -e)
fi
SSHOPT=(-o ConnectTimeout=20 -o StrictHostKeyChecking=accept-new)

./build.sh >/dev/null
read -r VERSION RELEASE < <(python3 - <<'PY'
import re, zipfile
t = zipfile.ZipFile("dist/mod_jumeau.zip").read("jumeau/version.php").decode()
v = re.search(r"->version\s*=\s*(\d+)", t).group(1)
r = re.search(r"->release\s*=\s*'([^']+)'", t).group(1)
print(v, r)
PY
)
echo "Archive : mod_jumeau $RELEASE ($VERSION)"

DEPOT="/root/mod_jumeau-$RELEASE.zip"
"${PRE[@]}" scp "${SSHOPT[@]}" -q dist/mod_jumeau.zip "$HOTE:$DEPOT"

"${PRE[@]}" ssh "${SSHOPT[@]}" "$HOTE" bash -s -- "$MOODLE" "$VERSION" "$RELEASE" "$FORCE" "$DEPOT" <<'DISTANT'
set -euo pipefail
M="$1"; VERSION="$2"; RELEASE="$3"; FORCE="$4"; DEPOT="$5"
[ -f "$M/config.php" ] || { echo "Pas de Moodle dans $M" >&2; exit 3; }
cd "$M"
if [ -d "$M/public/mod" ]; then MOD="$M/public/mod"; else MOD="$M/mod"; fi
CLI="$M/admin/cli"; [ -f "$CLI/upgrade.php" ] || CLI="$M/public/admin/cli"
WEB=$(stat -c %U "$M/config.php"); [ "$WEB" = root ] && WEB=www-data
PHP=(sudo -u "$WEB" php)

lire() { "${PHP[@]}" -r 'define("CLI_SCRIPT",1);require $argv[1]."/config.php";echo get_config("mod_jumeau",$argv[2]);' "$M" "$1"; }
AVANT=$(lire version || true)
echo "En place : ${AVANT:-aucune} ; dossier $MOD/jumeau"
if [ -n "$AVANT" ] && [ "$AVANT" -ge "$VERSION" ] && [ "$FORCE" != 1 ]; then
  echo "Déjà à jour : rien à faire."
  exit 0
fi

TMP=$(mktemp -d); trap 'rm -rf "$TMP"' EXIT
python3 -c 'import sys,zipfile; zipfile.ZipFile(sys.argv[1]).extractall(sys.argv[2])' "$DEPOT" "$TMP"
[ -f "$TMP/jumeau/version.php" ] || { echo "Archive invalide." >&2; exit 4; }

if [ -d "$MOD/jumeau" ]; then
  ANCIENNE=$(grep -oP "release\s*=\s*'\K[^']+" "$MOD/jumeau/version.php" || echo inconnue)
  SAUVE="/root/mod_jumeau-$ANCIENNE-sauvegarde-$(date +%Y%m%d-%H%M%S).tgz"
  tar -czf "$SAUVE" -C "$MOD" jumeau
  echo "Sauvegarde : $SAUVE"
fi

chown -R "$WEB:$WEB" "$TMP/jumeau"
rm -rf "$MOD/.jumeau-ancien"
[ -d "$MOD/jumeau" ] && mv "$MOD/jumeau" "$MOD/.jumeau-ancien"
mv "$TMP/jumeau" "$MOD/jumeau"

if ! "${PHP[@]}" "$CLI/upgrade.php" --non-interactive; then
  echo "La mise à niveau de Moodle a échoué. L'ancien dossier reste dans $MOD/.jumeau-ancien" >&2
  echo "et la sauvegarde dans /root. Voir Administration du site > Notifications." >&2
  exit 5
fi
rm -rf "$MOD/.jumeau-ancien"
"${PHP[@]}" "$CLI/purge_caches.php"

APRES=$(lire version)
[ "$APRES" = "$VERSION" ] || { echo "Version en base $APRES au lieu de $VERSION." >&2; exit 6; }
echo "Mis à jour : mod_jumeau $RELEASE ($APRES) en service."
DISTANT
