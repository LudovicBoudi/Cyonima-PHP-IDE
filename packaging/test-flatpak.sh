#!/usr/bin/env bash
#
# Vérifie que le Flatpak est installé et démarre en mode automatique.

set -euo pipefail

if ! flatpak info --user com.cyonima.Ide >/dev/null 2>&1; then
    echo "ÉCHEC : com.cyonima.Ide n'est pas installé"
    echo "Construire avec : flatpak-builder --user --install --force-clean build-dir packaging/flatpak/com.cyonima.Ide.json"
    exit 1
fi

DB_PROJECT="$(mktemp -d "${HOME}/.cyonima-db-test-XXXXXX")"
trap 'rm -rf "$DB_PROJECT"' EXIT

if ! timeout 60 flatpak run --user --command=sh com.cyonima.Ide -c \
    'test -d /app/share/cyonima/vendor/markrogoyski/math-php'; then
    echo "ÉCHEC : MathPHP absent du Flatpak" >&2
    exit 1
fi

if ! timeout 60 flatpak run --user --command=sh com.cyonima.Ide -c \
    'test -d /app/share/cyonima/vendor/rubix/ml && test -d /app/share/cyonima/vendor/phpstats/phibble'; then
    echo "ÉCHEC : data science absente du Flatpak" >&2
    exit 1
fi

EMBEDDED_MODULES="$(timeout 60 flatpak run --user --command=php com.cyonima.Ide -m 2>&1 || true)"

for extension in ffi tokenizer mbstring sqlite3 curl; do
    if ! printf '%s\n' "$EMBEDDED_MODULES" | grep -iqx "$extension"; then
        echo "ÉCHEC : extension PHP embarquée absente du Flatpak : $extension" >&2
        exit 1
    fi
done
mkdir -p "$DB_PROJECT/migrations"
printf 'CREATE TABLE notes (id INTEGER PRIMARY KEY, body TEXT);' \
    > "$DB_PROJECT/migrations/001_notes.sql"

DB_STATUS="$(timeout 60 flatpak run --user com.cyonima.Ide \
    db:status --project="$DB_PROJECT" 2>&1)"

case "$DB_STATUS" in
    *"en attente"*) ;;
    *)
        echo "ÉCHEC : db:status Flatpak" >&2
        echo "$DB_STATUS" >&2
        exit 1
        ;;
esac

DB_MIGRATE="$(timeout 60 flatpak run --user com.cyonima.Ide \
    db:migrate --project="$DB_PROJECT" 2>&1)"

case "$DB_MIGRATE" in
    *"1 migration(s) appliquée(s)"*) ;;
    *)
        echo "ÉCHEC : db:migrate Flatpak" >&2
        echo "$DB_MIGRATE" >&2
        exit 1
        ;;
esac

OUTPUT="$(timeout 60 flatpak run --user com.cyonima.Ide --auto 2>&1 \
    | grep "Fichier :" | tail -1 || true)"

case "$OUTPUT" in
    "Fichier : /tmp/cyonima_ide_demo.php"*)
        echo "Flatpak OK"
        echo "$OUTPUT"
        ;;
    *)
        echo "ÉCHEC : sortie inattendue"
        echo "$OUTPUT"
        exit 1
        ;;
esac
