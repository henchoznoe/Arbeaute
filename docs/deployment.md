# Déploiement sur Hostinger

Le déploiement reprend celui de Lecaramelartisanal. Une fusion dans `main` lance la CI complète, construit le paquet `dist/hostinger`, l'envoie par SSH dans un dossier privé à côté de `public_html`, vérifie les sommes SHA-256 et PHP 8.5, sauvegarde l'état actuel, publie, contrôle le site public, puis lance semantic-release.

## Mise en place (une seule fois)

1. **Clé de déploiement dédiée**, distincte de ta clé personnelle :

   ```bash
   ssh-keygen -t ed25519 -f ~/.ssh/arbeaute_deploy -C "arbeaute-deploy" -N ""
   ```

   Ajoute `~/.ssh/arbeaute_deploy.pub` dans hPanel → SSH, puis vérifie qu'elle fonctionne :

   ```bash
   ssh -i ~/.ssh/arbeaute_deploy -p 65002 u934965734@<hôte> 'echo ok'
   ```

2. **Empreinte du serveur.** La CI ne fait jamais confiance à un `ssh-keyscan` fait à la volée. On reprend l'entrée de `known_hosts` créée lors de ta première connexion, que tu as vérifiée :

   ```bash
   ssh-keygen -F '[<hôte>]:65002' | grep -v '^#'
   ```

3. **`api/.env` sur le serveur**, à créer une fois par SSH. Le déploiement refuse de publier s'il manque, et ne le modifie jamais :

   ```bash
   install -d ~/domains/<domaine>/public_html/api
   install -m 600 /dev/null ~/domains/<domaine>/public_html/api/.env
   nano ~/domains/<domaine>/public_html/api/.env
   ```

   Contenu : voir `api/.env.example`. La base de données et le SMTP s'y ajouteront aux phases 2 et 6.

4. **Environnement GitHub `production`**, limité à `main`, avec ses secrets et ses variables :

   | Nom                     | Type     | Valeur                                               |
   | ----------------------- | -------- | ---------------------------------------------------- |
   | `HOSTINGER_HOST`        | secret   | IP SSH affichée dans hPanel                          |
   | `HOSTINGER_USER`        | secret   | utilisateur SSH (`u…`)                               |
   | `HOSTINGER_SSH_KEY`     | secret   | contenu de `~/.ssh/arbeaute_deploy` (clé **privée**) |
   | `HOSTINGER_KNOWN_HOSTS` | secret   | ligne obtenue à l'étape 2                            |
   | `HOSTINGER_DEPLOY_PATH` | secret   | `/home/<utilisateur>/domains/<domaine>/public_html`  |
   | `HOSTINGER_SITE_ORIGIN` | variable | `https://<domaine>`                                  |
   | `HOSTINGER_PORT`        | variable | `65002` (valeur par défaut)                          |

   ```bash
   gh api -X PUT repos/henchoznoe/Arbeaute/environments/production \
     -F 'deployment_branch_policy[protected_branches]=false' \
     -F 'deployment_branch_policy[custom_branch_policies]=true'
   gh api -X POST repos/henchoznoe/Arbeaute/environments/production/deployment-branch-policies -f name=main
   gh secret set HOSTINGER_SSH_KEY --env production < ~/.ssh/arbeaute_deploy
   gh secret set HOSTINGER_KNOWN_HOSTS --env production --body "$(ssh-keygen -F '[<hôte>]:65002' | grep -v '^#')"
   gh secret set HOSTINGER_HOST --env production
   gh secret set HOSTINGER_USER --env production
   gh secret set HOSTINGER_DEPLOY_PATH --env production
   gh variable set HOSTINGER_SITE_ORIGIN --body 'https://<domaine>'
   gh variable set CATALOG_FROM_API --body 'false'
   ```

   `gh secret set` sans `--body` demande la valeur au clavier : elle n'apparaît ni dans l'historique du shell ni dans le dépôt.

Pendant la recette, `<domaine>` est le domaine temporaire Hostinger. Le jour de la bascule, `HOSTINGER_DEPLOY_PATH` devient le `public_html` de `arbeaute-bulle.ch` et `HOSTINGER_SITE_ORIGIN` devient `https://www.arbeaute-bulle.ch`, l'adresse canonique. Les scripts n'acceptent que ces deux formes de domaine.

## Mesure du site (PostHog)

Deux variables GitHub du dépôt, sans secret :

| Nom                  | Valeur                                                                                   |
| -------------------- | ---------------------------------------------------------------------------------------- |
| `POSTHOG_TOKEN`      | le jeton public du projet Arbeauté (`phc_…`), visible dans le site par nature            |
| `POSTHOG_PROJECT_ID` | `426339` ; sans elle, les cartes de code ne partent pas et les erreurs sont peu lisibles |

Sans `POSTHOG_TOKEN`, le site publié ne mesure rien et ne demande rien. Le retirer puis relancer la CI sur `main` arrête donc la mesure.

L'envoi des cartes de code passe par l'identité de GitHub Actions, sans clé enregistrée. PostHog doit l'approuver une fois, depuis le dépôt :

```bash
hog ci setup --scope error_tracking:write
```

Tant que ce n'est pas fait, l'étape échoue sans retenir la mise en ligne. Les cartes sont supprimées dans tous les cas : `pnpm package` refuse d'en publier une.

## Migrations de base

Après les contrôles et la sauvegarde des fichiers, `remote-release.sh` lance `php api/bin/migrate.php <public_html>/api` avec le `.env` du serveur, **avant** de publier le nouveau code. Une migration en échec arrête le déploiement et rien n'est publié. Un retour arrière ne relance pas les migrations et ne les annule pas.

La base n'est **pas** sauvegardée par le déploiement : la sauvegarde nocturne (`cron.php backup`, phase 6) et la sauvegarde hebdomadaire de Hostinger s'en chargent.

## Ce que le déploiement préserve

- `api/.env`, `api/storage/` et `media/uploads/` (les photos envoyées depuis l'administration) ;
- les anciennes ressources `assets/`, pour les onglets déjà ouverts ;
- tout fichier qui n'a pas été publié par un déploiement précédent.

Les sauvegardes de chaque release vont dans `~/domains/<domaine>/.arbeaute-releases/`, sans identifiants ni photos envoyées. Le disque n'est pas nettoyé automatiquement : surveille l'espace dans hPanel.

## Retour arrière

Avec l'identifiant affiché par le job de déploiement :

```bash
SSH_HOST=… SSH_USER=… DEPLOY_PATH=… bash scripts/rollback.sh <release-id>
```

Cela restaure les fichiers d'avant cette release. **Ça n'annule pas les migrations de base de données** : c'est l'une des raisons de la règle des suppressions en deux releases.

## Contrôles locaux

`scripts/test-deploy.sh` rejoue un déploiement puis un retour arrière dans un conteneur jetable, et vérifie ce qui doit être préservé. La CI le lance à chaque push. Il ne doit jamais tourner sur un compte d'hébergement.

## Catalogue et pages prérendues

Le build fige le catalogue (`scripts/catalog.ts`) puis prérend une page par
soin. Sur `main`, avec `CATALOG_FROM_API=true`, il le lit depuis
`<HOSTINGER_SITE_ORIGIN>/api/public/catalog` et **échoue** si l'API ne répond
pas : publier un catalogue périmé sans le savoir serait pire. Ailleurs, et
pour le tout premier déploiement, il prend `src/content/catalog.snapshot.json`.

`robots.txt` n'ouvre l'indexation que si `HOSTINGER_SITE_ORIGIN` vaut
`https://www.arbeaute-bulle.ch` ; le paquet refuse un robots.txt qui ne
correspond pas à sa cible.
