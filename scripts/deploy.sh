#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
source scripts/deployment-target.sh
RELEASE_ID=${RELEASE_ID:-$(git rev-parse HEAD)}
check_release_id "$RELEASE_ID"
test -f dist/hostinger/SHA256SUMS
STAGE="${DEPLOY_PATH%/public_html}/.arbeaute-releases/$RELEASE_ID"
"${SSH_COMMAND[@]}" "$SSH_DESTINATION" bash -s -- "$DEPLOY_PATH" "$RELEASE_ID" prepare < scripts/remote-release.sh
rsync -az -e "${SSH_COMMAND[*]}" dist/hostinger/ "$SSH_DESTINATION:$STAGE/"
"${SSH_COMMAND[@]}" "$SSH_DESTINATION" bash -s -- "$DEPLOY_PATH" "$RELEASE_ID" deploy < scripts/remote-release.sh
bash scripts/check-deployment.sh "$RELEASE_ID"
echo "Release $RELEASE_ID publiée. L'état précédent est sauvegardé à côté de public_html."
