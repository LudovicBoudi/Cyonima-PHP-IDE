#!/usr/bin/env bash
#
# Vérifie le bundle portable de bout en bout : construit, extrait dans un
# répertoire temporaire, lance la démo automatique et contrôle la sortie.

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
VERSION="test-$$"

VERSION="$VERSION" "$ROOT/packaging/build-portable.sh" >/dev/null

TMP="$(mktemp -d)"
trap 'rm -rf "$TMP" "$ROOT/dist/cyonima-$VERSION" "$ROOT/dist/cyonima-$VERSION-linux-x86_64.tar.gz"' EXIT

tar -xzf "$ROOT/dist/cyonima-$VERSION-linux-x86_64.tar.gz" -C "$TMP"

BIN="$TMP/cyonima-$VERSION/bin/cyonima"

# Isole le répertoire temporaire de la démo (sys_get_temp_dir côté PHP).
mkdir -p "$TMP/tmp"
export TMPDIR="$TMP/tmp"
EXPECTED="Fichier : $TMP/tmp/cyonima_ide_demo.php"

"$BIN" --version | grep -q "Cyonima" || {
    echo "ÉCHEC : --version"
    exit 1
}

BUNDLE="$(cd "$(dirname "$BIN")/.." && pwd)"
MATH_OUTPUT="$(CYONIMA_AUTOLOAD="$BUNDLE/autoload.php" \
    php -r 'require getenv("CYONIMA_AUTOLOAD"); echo \MathPHP\Statistics\Average::mean([1, 2, 3, 4]);' 2>&1)"

if [ "$MATH_OUTPUT" != "2.5" ]; then
    echo "ÉCHEC : MathPHP portable → ${MATH_OUTPUT:-<vide>}" >&2
    exit 1
fi

DS_OUTPUT="$(CYONIMA_AUTOLOAD="$BUNDLE/autoload.php" \
    php -r 'require getenv("CYONIMA_AUTOLOAD"); echo class_exists("Rubix\\ML\\Classifiers\\KNearestNeighbors") && class_exists("Phibble\\DataFrame") ? "ok" : "no";' 2>&1)"

if [ "$DS_OUTPUT" != "ok" ]; then
    echo "ÉCHEC : data science portable → ${DS_OUTPUT:-<vide>}" >&2
    exit 1
fi

DB_PROJECT="$TMP/dbproject"
mkdir -p "$DB_PROJECT/migrations"
printf 'CREATE TABLE notes (id INTEGER PRIMARY KEY, body TEXT);' \
    > "$DB_PROJECT/migrations/001_notes.sql"

"$BIN" db:status --project="$DB_PROJECT" | grep -q "en attente" || {
    echo "ÉCHEC : db:status portable"
    exit 1
}

"$BIN" db:migrate --project="$DB_PROJECT" | grep -q "1 migration(s) appliquée(s)" || {
    echo "ÉCHEC : db:migrate portable"
    exit 1
}

"$BIN" db:status --project="$DB_PROJECT" --json | grep -q '"applied": true' || {
    echo "ÉCHEC : db:status JSON portable"
    exit 1
}

OUTPUT="$("$BIN" --auto 2>&1 | grep "Fichier :" || true)"

case "$OUTPUT" in
    "$EXPECTED"*) ;;
    *)
        echo "ÉCHEC : fichier inattendu"
        echo "attendu : $EXPECTED"
        echo "obtenu  : ${OUTPUT:-<vide>}"
        exit 1
        ;;
esac

echo "Portable OK"
echo "$OUTPUT"
