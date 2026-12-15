#!/bin/sh
# Builds the release zip: aboville-sosa-<version>.zip containing the folder aboville-sosa/
# (the name webtrees expects in modules_v4/), without tests and development files.
set -e
cd "$(dirname "$0")"
VERSION=$(cat latest-version.txt)
grep -q "return '$VERSION';" src/AbovilleSosaModule.php || { echo "customModuleVersion() is not $VERSION"; exit 1; }
sh tests/run-all.sh > /dev/null
TMP=$(mktemp -d)
mkdir "$TMP/aboville-sosa"
cp -r module.php src resources LICENSE README.md CHANGELOG.md "$TMP/aboville-sosa/"
OUT="$(pwd)/aboville-sosa-$VERSION.zip"
rm -f "$OUT"
(cd "$TMP" && zip -qr "$OUT" aboville-sosa)
rm -rf "$TMP"
echo "$OUT"
