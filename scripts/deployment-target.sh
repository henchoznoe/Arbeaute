#!/usr/bin/env bash
# Sourcé par deploy.sh et rollback.sh : valide la cible avant toute connexion.
: "${SSH_HOST:?Configurer SSH_HOST}"
: "${SSH_USER:?Configurer SSH_USER}"
: "${DEPLOY_PATH:?Configurer DEPLOY_PATH}"
SSH_PORT=${SSH_PORT:-65002}

[[ "$SSH_HOST" =~ ^[a-zA-Z0-9.-]+$ && "$SSH_USER" =~ ^[a-zA-Z0-9_-]+$ && "$SSH_PORT" =~ ^[0-9]{1,5}$ ]] || exit 1
# Seuls le domaine définitif et le domaine temporaire Hostinger de la recette
# sont acceptés : une erreur de secret ne peut pas écraser un autre site.
[[ "$DEPLOY_PATH" =~ ^/home/[a-zA-Z0-9_-]+/domains/(arbeaute-bulle\.ch|[a-z0-9-]+\.hostingersite\.com)/public_html$ ]] || {
  echo 'DEPLOY_PATH doit désigner le public_html de ce site' >&2
  exit 1
}
SSH_COMMAND=(ssh -p "$SSH_PORT" -o BatchMode=yes -o StrictHostKeyChecking=yes)
SSH_DESTINATION="$SSH_USER@$SSH_HOST"

check_release_id() {
  [[ "$1" =~ ^[a-f0-9]{7,40}(-[0-9]{1,20}-[0-9]{1,6})?$ ]] || {
    echo 'Identifiant de release invalide' >&2
    exit 1
  }
}
