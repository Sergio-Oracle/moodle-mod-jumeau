#!/bin/bash
# Construit l'archive installable depuis « Administration du site > Plugins > Installer des plugins ».
# Le dossier racine de l'archive porte le nom du plugin sans son type : « jumeau ».
set -euo pipefail
cd "$(dirname "$0")"
rm -rf dist && mkdir -p dist
python3 - <<'PY'
import os, zipfile
src, component, folder = "mod/jumeau", "mod_jumeau", "jumeau"
with zipfile.ZipFile(f"dist/{component}.zip", "w", zipfile.ZIP_DEFLATED) as z:
    for root, dirs, files in os.walk(src):
        dirs[:] = sorted(d for d in dirs if d not in ("tests", "__pycache__"))
        for f in sorted(files):
            path = os.path.join(root, f)
            z.write(path, os.path.join(folder, os.path.relpath(path, src)))
PY
( cd dist && sha256sum *.zip > SHA256SUMS.txt && ls -la *.zip && cat SHA256SUMS.txt )
