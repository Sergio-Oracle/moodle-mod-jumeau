#!/bin/bash
# Construit dist/mod_jumeau.zip, installable depuis « Administration du site > Plugins > Installer des plugins ».
# Le plugin est a la racine du depot : le bouton GitHub « Code > Download ZIP » donne aussi une archive
# installable (Moodle lit version.php et renomme lui-meme le dossier racine en « jumeau »).
# Le dossier racine de dist/mod_jumeau.zip porte deja le nom du plugin sans son type : « jumeau ».
set -euo pipefail
cd "$(dirname "$0")"
rm -rf dist && mkdir -p dist
python3 - <<'PY'
import os, zipfile
# Hors du plugin installe : outils du depot et archives (memes exclusions que .gitattributes).
EXCLUDE_DIRS = {".git", "dist", "tests", "__pycache__", ".github"}
EXCLUDE_FILES = {"build.sh", "mettre-a-jour.sh", ".gitattributes", ".gitignore"}
with zipfile.ZipFile("dist/mod_jumeau.zip", "w", zipfile.ZIP_DEFLATED) as z:
    for root, dirs, files in os.walk("."):
        dirs[:] = sorted(d for d in dirs if d not in EXCLUDE_DIRS)
        for f in sorted(files):
            path = os.path.join(root, f)
            rel = os.path.relpath(path, ".")
            if rel in EXCLUDE_FILES:
                continue
            z.write(path, os.path.join("jumeau", rel))
PY
( cd dist && sha256sum *.zip > SHA256SUMS.txt && ls -la *.zip && cat SHA256SUMS.txt )
