#!/usr/bin/env bash
# Contrôles publics après publication. Aucune réservation ni aucun e-mail.
set -euo pipefail
RELEASE=$1
ORIGIN=${SITE_ORIGIN:?Configurer SITE_ORIGIN}
[[ "$ORIGIN" =~ ^https://(www\.arbeaute-bulle\.ch|[a-z0-9-]+\.hostingersite\.com)$ ]] || {
  echo 'SITE_ORIGIN doit être https://www.arbeaute-bulle.ch ou le domaine temporaire Hostinger' >&2
  exit 1
}
# Le cookie d'aperçu contrôle le vrai site même pendant une maintenance.
CURL=(curl --disable --silent --show-error --max-time 20 --cookie apercu=1)

expect_status() {
  local expected=$1 path=$2 status
  status=$("${CURL[@]}" --output /dev/null --write-out '%{http_code}' "$ORIGIN$path")
  [[ "$status" == "$expected" ]] || {
    printf '%s a répondu %s au lieu de %s\n' "$path" "$status" "$expected" >&2
    return 1
  }
}

expect_status 200 /
expect_status 200 /reservation
expect_status 200 /sitemap.xml
expect_status 404 /__controle_deploiement_404__
expect_status 200 /api/health
expect_status 403 /api/.env
test "$("${CURL[@]}" --fail "$ORIGIN/deployment-version.txt?release=$RELEASE")" = "$RELEASE"
