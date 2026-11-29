#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."

destination=${1:-dist}
mkdir -p "$destination"
destination=$(realpath "$destination")
stage=$(mktemp -d)
trap 'rm -r -- "$stage"' EXIT
mkdir "$stage/clictopay"
cp -R clictopay.php config.xml composer.json LICENSE README.md README.en.md CHANGELOG.md logo.png \
    config controllers logos src translations upgrade views "$stage/clictopay/"

python3 - "$stage/clictopay/composer.json" <<'PY'
import json
import sys
from pathlib import Path

path = Path(sys.argv[1])
manifest = json.loads(path.read_text())
manifest.pop('require-dev')
path.write_text(json.dumps(manifest, indent=4) + '\n')
PY
if command -v composer >/dev/null; then
    composer --working-dir="$stage/clictopay" install --no-dev --optimize-autoloader --no-interaction
else
    docker run --rm --user "$(id -u):$(id -g)" -e COMPOSER_HOME=/tmp \
        -v "$stage/clictopay:/app" -w /app composer:2 install --no-dev --optimize-autoloader --no-interaction
fi
rm "$stage/clictopay/composer.lock"

if [ -n "${PACKAGE_VERSION:-}" ]; then
    grep -Fxq "    <version>${PACKAGE_VERSION#v}</version>" "$stage/clictopay/config.xml"
fi
(cd "$stage" && zip -qr clictopay.zip clictopay)
mv -f "$stage/clictopay.zip" "$destination/clictopay.zip"
unzip -tq "$destination/clictopay.zip"
