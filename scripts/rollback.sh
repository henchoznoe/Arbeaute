#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
source scripts/deployment-target.sh
RELEASE=${1:?Indiquer la release à annuler}
check_release_id "$RELEASE"
"${SSH_COMMAND[@]}" "$SSH_DESTINATION" bash -s -- "$DEPLOY_PATH" "$RELEASE" rollback < scripts/remote-release.sh
echo "Retour arrière effectué. Vérifier le site public ; api/.env et les fichiers envoyés sont conservés."
