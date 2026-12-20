#!/usr/bin/env bash
# Uniquement dans un conteneur jetable, jamais sur un compte d'hébergement.
set -euo pipefail
test "${DEPLOY_FIXTURE:-}" = 1
export PHP_BIN=/usr/local/bin/php
TARGET=/home/test/domains/arbeaute-bulle.ch/public_html
BASE=${TARGET%/public_html}/.arbeaute-releases
RELEASE=1234567890abcdef-42-1
test ! -e "$TARGET"
mkdir -p "$TARGET/api/storage" "$TARGET/assets" "$TARGET/media/uploads" "$BASE/$RELEASE/api/vendor" "$BASE/$RELEASE/api/bin" "$BASE/$RELEASE/new-route" "$BASE/$RELEASE/assets"
printf 'old page' > "$TARGET/index.html"
printf '<?php // old API\n' > "$TARGET/api/index.php"
printf 'DB_PASSWORD=preserve-me\n' > "$TARGET/api/.env"
printf 'runtime counter' > "$TARGET/api/storage/counter"
printf 'photo' > "$TARGET/media/uploads/soin.webp"
printf 'old asset' > "$TARGET/assets/old.js"
printf 'unrelated manual file' > "$TARGET/manual.txt"
STAGE=$BASE/$RELEASE
printf 'new page' > "$STAGE/index.html"
printf '<?php // new API\n' > "$STAGE/api/index.php"
printf '<?php // test autoload\n' > "$STAGE/api/vendor/autoload.php"
printf 'new route' > "$STAGE/new-route/index.html"
# Le migrateur factice note le dossier d'environnement reçu, celui de l'API en ligne.
printf '<?php file_put_contents(dirname($argv[1], 2) . "/migrated.txt", $argv[1]);\n' > "$STAGE/api/bin/migrate.php"
printf 'new asset' > "$STAGE/assets/new.js"
(cd "$STAGE"; find . -type f | sed 's|^./||' | sort > deployment-manifest.txt; sha256sum index.html api/index.php api/vendor/autoload.php api/bin/migrate.php new-route/index.html assets/new.js > SHA256SUMS)

bash scripts/remote-release.sh "$TARGET" "$RELEASE" deploy
grep -q 'new page' "$TARGET/index.html"
grep -q 'preserve-me' "$TARGET/api/.env"
test -f "$TARGET/api/storage/counter"
test -f "$TARGET/media/uploads/soin.webp"
test -f "$TARGET/assets/old.js"
test -f "$TARGET/manual.txt"
test -f "$TARGET/new-route/index.html"
test "$(cat "$TARGET/deployment-version.txt")" = "$RELEASE"
test "$(cat "${TARGET%/public_html}/migrated.txt")" = "$TARGET/api"
if tar -tzf "$BASE/$RELEASE-before.tar.gz" | grep -q '\.env'; then echo 'La sauvegarde contient des identifiants' >&2; exit 1; fi
if tar -tzf "$BASE/$RELEASE-before.tar.gz" | grep -q 'uploads'; then echo 'La sauvegarde contient les photos envoyées' >&2; exit 1; fi
if bash scripts/remote-release.sh "$TARGET" "$RELEASE" deploy; then echo 'Instantané de retour arrière écrasé' >&2; exit 1; fi

rm "${TARGET%/public_html}/migrated.txt"
bash scripts/remote-release.sh "$TARGET" "$RELEASE" rollback
# Un retour arrière ne relance jamais les migrations.
test ! -e "${TARGET%/public_html}/migrated.txt"
grep -q 'old page' "$TARGET/index.html"
grep -q 'old API' "$TARGET/api/index.php"
grep -q 'preserve-me' "$TARGET/api/.env"
test -f "$TARGET/api/storage/counter"
test -f "$TARGET/media/uploads/soin.webp"
test -f "$TARGET/manual.txt"
test -f "$TARGET/assets/old.js"
test -f "$TARGET/assets/new.js"
test ! -e "$TARGET/new-route"
test ! -e "$TARGET/deployment-version.txt"
test ! -e "$BASE/.deploy-lock"

# Une cible hors des domaines autorisés est refusée avant toute écriture.
OTHER=/home/test/domains/autre-site.ch/public_html
mkdir -p "$OTHER"
if bash scripts/remote-release.sh "$OTHER" "$RELEASE" prepare; then echo 'Un autre domaine a été accepté' >&2; exit 1; fi
echo 'Fixture réussie : identifiants, état d’exécution, photos envoyées, fichiers étrangers et anciennes ressources conservés.'
