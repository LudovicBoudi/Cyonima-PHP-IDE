#!/usr/bin/env bash
#
# Vérifie l'AppImage : lancement autonome, PHP embarqué, scénario automatique.

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
APPIMAGE="${APPIMAGE:-$(ls -t "$ROOT"/dist/Cyonima-*-x86_64.AppImage 2>/dev/null | head -1 || true)}"

if [ -z "${APPIMAGE:-}" ] || [ ! -x "$APPIMAGE" ]; then
    echo "ÉCHEC : aucune AppImage trouvée dans dist/" >&2
    echo "Lancer : packaging/appimage/build-appimage.sh" >&2
    exit 1
fi

echo "Test de $APPIMAGE"

# 1) --version sans environnement utilisateur (pas de PHP de l'hôte dans PATH).
VERSION_OUTPUT="$(env -i HOME="$HOME" DISPLAY="${DISPLAY:-:0}" \
    XAUTHORITY="${XAUTHORITY:-}" APPIMAGE_EXTRACT_AND_RUN=1 \
    "$APPIMAGE" --version 2>&1 | tail -1)"

EXPECTED_VERSION="$(cat "$ROOT/VERSION" 2>/dev/null || echo 0.3.0)"
if [ "$VERSION_OUTPUT" != "Cyonima-PHP-IDE $EXPECTED_VERSION" ]; then
    echo "ÉCHEC : --version → ${VERSION_OUTPUT:-<vide>}" >&2
    exit 1
fi

# 2) MathPHP embarqué dans l’AppImage.
EXTRACT_DIR="$(mktemp -d)"
if ! (cd "$EXTRACT_DIR" && "$APPIMAGE" --appimage-extract >/dev/null 2>&1); then
    echo "ÉCHEC : extraction de l’AppImage" >&2
    exit 1
fi

if [ ! -d "$EXTRACT_DIR/squashfs-root/usr/share/cyonima/vendor/markrogoyski/math-php" ]; then
    echo "ÉCHEC : MathPHP absent de l’AppImage" >&2
    exit 1
fi

if [ ! -d "$EXTRACT_DIR/squashfs-root/usr/share/cyonima/vendor/rubix/ml" ] \
    || [ ! -d "$EXTRACT_DIR/squashfs-root/usr/share/cyonima/vendor/phpstats/phibble" ]; then
    echo "ÉCHEC : data science absente de l’AppImage" >&2
    exit 1
fi

# Extensions requises par l’IDE embarqué (pliage, GTK, base, réseau).
EMBEDDED_MODULES="$(cd "$EXTRACT_DIR/squashfs-root" && LD_LIBRARY_PATH="$PWD/usr/lib" ./usr/bin/php -m 2>&1 || true)"

for extension in ffi tokenizer mbstring sqlite3 curl; do
    if ! printf '%s\n' "$EMBEDDED_MODULES" | grep -iqx "$extension"; then
        echo "ÉCHEC : extension PHP embarquée absente : $extension" >&2
        exit 1
    fi
done

# 3) Migrations SQLite avec le PHP embarqué (FFI + libsqlite3).
DB_PROJECT="$(mktemp -d)"
trap 'rm -rf "$DB_PROJECT" "$EXTRACT_DIR"' EXIT
mkdir -p "$DB_PROJECT/migrations"
printf 'CREATE TABLE notes (id INTEGER PRIMARY KEY, body TEXT);' \
    > "$DB_PROJECT/migrations/001_notes.sql"

DB_STATUS="$(env -i HOME="$HOME" DISPLAY="${DISPLAY:-:0}" \
    XAUTHORITY="${XAUTHORITY:-}" APPIMAGE_EXTRACT_AND_RUN=1 \
    "$APPIMAGE" db:status --project="$DB_PROJECT" 2>&1)"

case "$DB_STATUS" in
    *"en attente"*) ;;
    *)
        echo "ÉCHEC : db:status AppImage" >&2
        echo "$DB_STATUS" >&2
        exit 1
        ;;
esac

DB_MIGRATE="$(env -i HOME="$HOME" DISPLAY="${DISPLAY:-:0}" \
    XAUTHORITY="${XAUTHORITY:-}" APPIMAGE_EXTRACT_AND_RUN=1 \
    "$APPIMAGE" db:migrate --project="$DB_PROJECT" 2>&1)"

case "$DB_MIGRATE" in
    *"1 migration(s) appliquée(s)"*) ;;
    *)
        echo "ÉCHEC : db:migrate AppImage" >&2
        echo "$DB_MIGRATE" >&2
        exit 1
        ;;
esac

# 4) Scénario automatique complet (GTK système requis).
OUTPUT="$(APPIMAGE_EXTRACT_AND_RUN=1 timeout 60 "$APPIMAGE" --auto 2>&1 \
    | grep "Fichier :" | tail -1 || true)"

case "$OUTPUT" in
    "Fichier : /tmp/cyonima_ide_demo.php"*)
        echo "AppImage OK"
        echo "$OUTPUT"
        ;;
    *)
        echo "ÉCHEC : sortie inattendue" >&2
        echo "$OUTPUT" >&2
        exit 1
        ;;
esac
