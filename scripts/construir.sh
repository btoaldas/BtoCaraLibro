#!/usr/bin/env bash
# Genera dist/btocaralibro.zip, listo para Plugins > Añadir nuevo > Subir plugin.
set -euo pipefail
cd "$(dirname "$0")/.."
tmp="$(mktemp -d)"; trap 'rm -rf "$tmp"' EXIT
mkdir -p "$tmp/btocaralibro" dist
cp -R btocaralibro.php uninstall.php includes languages LICENSE README.md README.en.md "$tmp/btocaralibro/"
find "$tmp" -name .DS_Store -delete
rm -f dist/btocaralibro.zip
(cd "$tmp" && zip -qrX - btocaralibro) > dist/btocaralibro.zip
unzip -l dist/btocaralibro.zip
