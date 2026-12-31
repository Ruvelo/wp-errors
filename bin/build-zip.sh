#!/usr/bin/env bash
# Builds build/ruvelo-errors.zip: the plugin as WordPress.org and the
# GitHub release ship it. No Composer needed at runtime (the plugin has its
# own PSR-4 loader), so vendor/ isn't included.
set -euo pipefail
cd "$(dirname "$0")/.."

out=build/ruvelo-errors
rm -rf build && mkdir -p "$out"
cp ruvelo-errors.php uninstall.php readme.txt LICENSE "$out/"
cp -R assets src views languages "$out/"
if command -v zip >/dev/null; then
    (cd build && zip -qr ruvelo-errors.zip ruvelo-errors)
else
    (cd build && python3 -m zipfile -c ruvelo-errors.zip ruvelo-errors)
fi
echo "build/ruvelo-errors.zip ($(du -h build/ruvelo-errors.zip | cut -f1))"
