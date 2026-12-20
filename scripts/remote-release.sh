#!/usr/bin/env bash
# Exécuté sur le serveur Hostinger par deploy.sh et rollback.sh, via SSH.
set -euo pipefail
TARGET=$1
RELEASE=$2
MODE=$3
[[ "$TARGET" =~ ^/home/[a-zA-Z0-9_-]+/domains/(arbeaute-bulle\.ch|[a-z0-9-]+\.hostingersite\.com)/public_html$ && "$RELEASE" =~ ^[a-f0-9]{7,40}(-[0-9]{1,20}-[0-9]{1,6})?$ ]] || exit 1
test -d "$TARGET"
test "$(realpath "$TARGET")" = "$TARGET"
SITE_DIR=${TARGET%/public_html}
BASE="$SITE_DIR/.arbeaute-releases"
test ! -L "$BASE"
mkdir -p "$BASE"
chmod 700 "$BASE"
mkdir "$BASE/.deploy-lock" || { echo 'Un autre déploiement est en cours' >&2; exit 1; }
cleanup() {
  if [[ -n ${ROLLBACK_STAGE:-} ]]; then rm -rf -- "$ROLLBACK_STAGE"; fi
  if [[ -n ${BACKUP_TEMP:-} ]]; then rm -f -- "$BACKUP_TEMP"; fi
  rmdir "$BASE/.deploy-lock"
}
trap cleanup EXIT
STAGE="$BASE/$RELEASE"

for directory in api assets media; do test ! -L "$TARGET/$directory"; done
if [[ "$MODE" == prepare ]]; then
  test ! -e "$BASE/$RELEASE-before.tar.gz"
  mkdir -m 700 "$STAGE"
  exit 0
fi

if [[ "$MODE" == rollback ]]; then
  test -f "$BASE/$RELEASE-before.tar.gz"
  ROLLBACK_STAGE=$(mktemp -d "$BASE/rollback.XXXXXX")
  STAGE=$ROLLBACK_STAGE
  tar -xzf "$BASE/$RELEASE-before.tar.gz" -C "$STAGE"
elif [[ "$MODE" == deploy ]]; then
  test -d "$STAGE" && test "$(realpath "$STAGE")" = "$STAGE"
  (cd "$STAGE" && sha256sum -c SHA256SUMS > /dev/null)
  # Binaire relevé sur le serveur le 18.12.2026 (PHP 8.5.14).
  PHP_BIN=${PHP_BIN:-/usr/bin/php}
  test -x "$PHP_BIN"
  "$PHP_BIN" -r 'exit(PHP_VERSION_ID >= 80500 && PHP_VERSION_ID < 80600 ? 0 : 1);'
  find "$STAGE/api" -name '*.php' -print0 | xargs -0 -n1 "$PHP_BIN" -l > /dev/null
  "$PHP_BIN" -r 'require $argv[1];' "$STAGE/api/vendor/autoload.php"
  test -f "$TARGET/api/.env" && test ! -L "$TARGET/api/.env"
  printf '%s\n' "$RELEASE" > "$STAGE/deployment-version.txt"
else
  exit 1
fi
test -f "$STAGE/index.html"
test -f "$STAGE/api/index.php"
# Sauvegarde hors de la racine web, sans identifiants ni fichiers envoyés par
# l'administration : ceux-là ne dépendent pas d'une release.
BACKUP="$BASE/$RELEASE-before.tar.gz"
if [[ "$MODE" == rollback ]]; then BACKUP="$BASE/rollback-$(date +%s)-$$-before.tar.gz"; fi
test ! -e "$BACKUP" || { echo 'Cette release existe déjà ; son instantané de retour arrière est conservé' >&2; exit 1; }
BACKUP_TEMP=$(mktemp "$BASE/backup.XXXXXX")
tar --exclude='./api/.env' --exclude='./api/.env.*' --exclude='./api/storage' --exclude='./media/uploads' --exclude='./.env' -czf "$BACKUP_TEMP" -C "$TARGET" .
mv -- "$BACKUP_TEMP" "$BACKUP"
# Les migrations passent avant la publication : le nouveau code ne sert
# jamais une base pas encore migrée. Un retour arrière ne les annule pas,
# d'où la règle des suppressions en deux releases.
if [[ "$MODE" == deploy && -f "$STAGE/api/bin/migrate.php" ]]; then
  "$PHP_BIN" "$STAGE/api/bin/migrate.php" "$TARGET/api"
fi
# Les ressources versionnées sont conservées pour les onglets déjà ouverts.
for directory in assets media; do
  if [ -d "$STAGE/$directory" ]; then mkdir -p "$TARGET/$directory"; rsync -ac "$STAGE/$directory/" "$TARGET/$directory/"; fi
done
mkdir -p "$TARGET/api"
rsync -ac --delete --exclude='/.env' --exclude='/.env.*' --exclude='/storage/' "$STAGE/api/" "$TARGET/api/"
# Ne supprime que les fichiers de la release précédente absents de la nouvelle ;
# les fichiers étrangers au déploiement ne sont jamais touchés.
if [ -f "$TARGET/deployment-manifest.txt" ]; then
  while IFS= read -r managed; do
    case "$managed" in assets/*|media/*|api/*|.htaccess|.env*|/*|*..*|*\\*) continue ;; esac
    [[ "$managed" =~ ^[a-zA-Z0-9_./-]+$ ]] || continue
    if [ ! -e "$STAGE/$managed" ] && [ -f "$TARGET/$managed" ]; then
      rm -- "$TARGET/$managed"
      parent=$(dirname "$TARGET/$managed")
      while [ "$parent" != "$TARGET" ] && rmdir "$parent" 2>/dev/null; do parent=$(dirname "$parent"); done
    fi
  done < "$TARGET/deployment-manifest.txt"
fi
# Les droits du dossier de préparation (700) ne doivent pas passer à la racine web.
rsync -ac --no-perms --no-owner --no-group --exclude='/assets/' --exclude='/media/' --exclude='/api/' --exclude='/.env*' "$STAGE/" "$TARGET/"
if [[ ! -f "$STAGE/deployment-version.txt" ]]; then rm -f -- "$TARGET/deployment-version.txt"; fi
# Le site en ligne contient désormais le catalogue lu par ce build : l'écran
# « Mise en ligne » de l'administration repasse à « Site à jour ». Un échec
# ici ne défait pas la publication, il laisse seulement l'état en attente.
if [[ "$MODE" == deploy && -f "$STAGE/api/catalog-version.txt" ]]; then
  "$PHP_BIN" "$TARGET/api/bin/cron.php" published || echo "Instant de publication non noté" >&2
fi
echo "$MODE terminé pour $RELEASE"
