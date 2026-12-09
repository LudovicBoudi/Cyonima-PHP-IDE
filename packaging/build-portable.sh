#!/usr/bin/env bash
#
# Construit un bundle portable (tar.gz) de Cyonima.
# Le bundle dépend du PHP et de GTK4 du système ; voir packaging/README.md.

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DEFAULT_VERSION="$(cat "$ROOT/VERSION" 2>/dev/null || echo 0.3.0)"
VERSION="${VERSION:-$DEFAULT_VERSION}"
NAME="cyonima-${VERSION}"
DEST="$ROOT/dist/$NAME"
ARCHIVE="$ROOT/dist/${NAME}-linux-x86_64.tar.gz"

rm -rf "$DEST" "$ARCHIVE"
mkdir -p "$DEST"

cp -r \
    "$ROOT/autoload.php" \
    "$ROOT/bin" \
    "$ROOT/src" \
    "$ROOT/runtime" \
    "$ROOT/examples" \
    "$ROOT/spec" \
    "$ROOT/packaging" \
    "$ROOT/composer.json" \
    "$ROOT/README.md" \
    "$ROOT/CHANGELOG.md" \
    "$ROOT/CONTRIBUTING.md" \
    "$ROOT/LICENSE" \
    "$ROOT/VERSION" \
    "$DEST/"

if [ -d "$ROOT/vendor" ]; then
    cp -r "$ROOT/vendor" "$DEST/"
fi

if [ -f "$ROOT/composer.lock" ]; then
    cp "$ROOT/composer.lock" "$DEST/"
fi

mkdir -p "$DEST/share/applications" "$DEST/share/icons/hicolor/scalable/apps" "$DEST/share/metainfo"
cp "$ROOT/packaging/com.cyonima.Ide.desktop" "$DEST/share/applications/"
cp "$ROOT/packaging/com.cyonima.Ide.metainfo.xml" "$DEST/share/metainfo/"
cp "$ROOT/packaging/icon/com.cyonima.Ide.svg" "$DEST/share/icons/hicolor/scalable/apps/"

install -m 0755 "$ROOT/packaging/AppRun" "$DEST/AppRun"
install -m 0755 "$ROOT/bin/cyonima" "$DEST/bin/cyonima"
install -m 0644 "$ROOT/bin/cyonima.php" "$DEST/bin/cyonima.php"

# Retire les artefacts de développement éventuellement copiés.
rm -rf "$DEST/bin/cyonima-gen"

tar -C "$ROOT/dist" -czf "$ARCHIVE" "$NAME"

echo "Bundle  : $DEST"
echo "Archive : $ARCHIVE ($(du -h "$ARCHIVE" | cut -f1))"
