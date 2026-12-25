# Migration d'Arbeauté de Vercel vers Hostinger (React + Vite + PHP + MariaDB)

## Contexte

Arbeauté (salon d'Arzu à Bulle) tourne aujourd'hui sur le Vercel perso de Noé : Next.js 16 avec Cache Components, deux bases Neon (prod et preview), Resend, Vercel Blob, des crons Vercel et Vercel Analytics. Noé veut se retirer de l'hébergement : Arzu doit payer et posséder l'hébergement, et le projet ne doit plus consommer son quota Vercel Hobby.

Ce qui est décidé :

- **Réécriture complète**, sur le modèle de `Lecaramelartisanal` : React Router v8 + Vite pour les pages prérendues et les écrans client, une API **PHP 8.5 en Slim 4** et **MariaDB**, l'hébergement mutualisé Hostinger ne proposant ni PostgreSQL ni serveur Node persistant ;
- les e-mails partent par le **SMTP Hostinger** (PHPMailer), Resend est abandonné ;
- **plus de previews** : CI sur les PR, déploiement de `main` uniquement ;
- **plus d'analytics** : seulement Google Search Console ;
- les pages publiques sont **prérendues depuis le catalogue en base**. Quand Arzu modifie un soin, PHP lance automatiquement le workflow de déploiement ;
- le code part dans un **nouveau dépôt** sur le GitHub de Noé, qui reste mainteneur. Tout ce qui est hébergé (Hostinger, boîte mail, base) passe au nom d'Arzu ;
- le plan est **Hostinger Premium** : le SSH, indispensable au déploiement automatique, n'existe qu'à partir de Premium (vérifié par Noé dans hPanel).

La bascule a eu lieu le 22 décembre 2026. L'ancien dépôt est archivé sous `henchoznoe/Arbeaute-legacy`.

## Limites du plan Premium (doc Hostinger v6) et leurs conséquences

| Limite Premium                                                                               | Conséquence                                                                                                                                                                                                                                                                                                                                                               |
| -------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| SSH disponible (vérifié)                                                                     | Déploiement par rsync/SSH comme Caramel, migrations lancées en SSH.                                                                                                                                                                                                                                                                                                       |
| 3 sites, 20 Go, 400 000 inodes                                                               | `vendor/` + build + images + sauvegardes tiennent largement. Pas de staging permanent (choix « plus de preview ») : la recette se fait sur le domaine temporaire Hostinger avant la bascule DNS.                                                                                                                                                                          |
| 10 bases MariaDB, 3 Go max chacune                                                           | Une base prod, une base de recette à supprimer après la bascule.                                                                                                                                                                                                                                                                                                          |
| 1 cœur / 2 Go RAM / 40 workers PHP                                                           | Largement assez pour un salon, à condition que les créneaux restent calculés en mémoire avec 4 requêtes, comme aujourd'hui.                                                                                                                                                                                                                                               |
| 2 boîtes mail par site                                                                       | `noreply@arbeaute-bulle.ch` pour l'envoi, la 2e reste libre pour Arzu.                                                                                                                                                                                                                                                                                                    |
| Débit d'envoi SMTP : 10/min et 100/jour sur Single, **valeur Premium à relever dans hPanel** | L'envoi passe par une file à débit limité (voir e-mails). Le quota affiché dans `/admin/emails` vient d'une variable `.env` et remplace les 100/3000 de Resend.                                                                                                                                                                                                           |
| Relevé le 18.12.2026                                                                         | **MariaDB 12.3.4** (binlog actif, `CREATE TRIGGER` autorisé) ; **PHP 8.5.14** en ligne de commande à `/usr/bin/php` ; SSH sur le port 65002 ; crons hPanel à la minute près, en mode PHP (`/usr/bin/php /home/<utilisateur>/…`) ; **sauvegardes Hostinger hebdomadaires**, conservées 7 semaines, sans sauvegarde manuelle sur Premium ; **SMTP : 100 e-mails par jour**. |

## Architecture cible (nouveau dépôt, structure calquée sur Caramel)

```
src/            React Router v8 (framework, ssr:false) – pages publiques prérendues + SPA admin/réservation
api/            Slim 4 · PSR-4 `Arbeaute\` · PDO MariaDB · PHPMailer · phpdotenv · PHPStan max · PHPUnit
api/migrations/ SQL numérotés + table schema_migrations, appliqués par `bin/migrate.php`
api/bin/        migrate.php, cron.php (reminders | weekly-digest | outbox | publish | backup)
scripts/        media.ts, seo.ts (sitemap/robots), package.ts, deploy.sh, remote-release.sh, rollback.sh, smoke.mjs
docker/         php.Dockerfile (Apache+PHP 8.5), node.Dockerfile ; compose : frontend, api, mariadb, mailpit, preview
public/.htaccess  hôte canonique, slash final, pages prérendues, fallback SPA, en-têtes de sécurité, cache immuable
```

### Frontend (`src/`)

- `react-router.config.ts` : `ssr: false`. Le prérendu couvre `/`, `/prestations`, `/prestations/:slug`, `/forfaits`, `/institut`, `/contact`, les pages légales, `/offline` et `/404`. La liste des slugs vient de `GET /api/public/catalog` au build, avec en secours un instantané JSON commité pour le tout premier build.
- `/reservation`, `/mes-rendez-vous` et `/admin/*` sont des routes client (`clientLoader`/`clientAction` qui appellent l'API). Le HTML qu'elles servent est la coquille SPA, en `noindex` pour l'espace client et l'admin.
- Les composants sont repris de `components/` (shadcn, radix-ui, Tailwind 4, lucide). Ce qui touche à Next est remplacé : `next/link` → `Link`, `next/navigation` → hooks React Router, `next/image` → `<img srcset>` avec les variantes générées. La logique purement d'affichage est copiée telle quelle : `lib/utils/format.ts`, `lib/reservation/calendar-view.ts`, `confirmation-wording.ts`, `lib/admin/booking-settings-wording.ts`, `docs/vocabulaire.md`.
- SEO : `meta` par route à partir de `lib/config/seo.ts` (canonical, OG, Twitter, JSON-LD `WebSite`/`BeautySalon`/`Service` avec horaires et fourchette de prix). Image OG générée au build (comme le `media.ts` de Caramel). `scripts/seo.ts` produit `sitemap.xml` (avec `lastModified` des soins) et `robots.txt`. Le build de preview est en `noindex`.
- Les prix et les horaires sont rechargés côté client au montage (`/api/public/catalog`), donc l'écran est juste même pendant les ~5 min d'un rebuild.
- PWA : les deux manifests deviennent des fichiers statiques (`/manifest.webmanifest`, `/admin/manifest.webmanifest`). `public/sw.js` et `/offline` sont repris.
- Le budget JS par route est vérifié par `scripts/verify-build.ts`, qui remplace `scripts/verify-build-quality.ts`.

### API PHP (`api/`, Slim 4)

- Middlewares : JSON, session admin/client, **CSRF** (vérification `Origin`/`Host` comme `hasSameOrigin()` + en-tête `X-Requested-With` obligatoire sur les mutations), rate limit, erreurs JSON homogènes.
- Modules, un par fichier d'actions actuel (`lib/actions/*.ts` → `api/src/Action/*`) : reservation, late-requests, catalog, packages, admin-agenda, admin-agenda-settings, admin-booking-settings, admin-reschedule, admin-appointment-status, admin-customers, admin-data (exports CSV), admin-emails, admin-late-requests, admin-search, admin-auth, messages. Les modules domaine `lib/reservation`, `lib/admin`, `lib/packages`, `lib/email` → `api/src/Domain/*`.
- **Ports TS → PHP à faire en priorité, tests compris** (les tests Vitest actuels servent de spécification et sont traduits en PHPUnit avec les mêmes cas) :
  - moteur de créneaux `lib/reservation/availability.ts` (`loadAvailabilityWindow` avec 4 requêtes, `computeSlotsForDay` pur, `getAvailableSlotsByDate`, `findNextAvailableSlot`) ;
  - fuseau horaire `lib/reservation/time.ts` (`DateTimeImmutable` + `Europe/Zurich`, clés `YYYY-MM-DD`, délai fixe de 24 h réelles) ;
  - `late-requests.ts`, `booking-window.ts`, `booking-settings.ts`, `opening-hours.ts`, `customers.ts`/`identity.ts`, `packages/*`, `realdeals.ts`, `rate-limit.ts`.
- Sessions : réimplémenter les cookies HMAC de `lib/core/session.ts` (admin 30 j, client 15 min, sujet = id client, `identityVersion`) en **reprenant les mêmes secrets**.
- `/mes-rendez-vous/connexion?email=` reste une URL publique, réécrite par `.htaccess` vers PHP, pour que les liens des e-mails déjà envoyés continuent de marcher (`lib/reservation/manage-link.ts`).
- Images : l'upload admin passe en multipart vers PHP. GD ou Imagick génère des variantes WebP/JPEG (96, 192, 384, 828, 1080). Les fichiers vont dans `public_html/media/uploads/`, que le déploiement conserve. Le chemin est stocké en base à la place de l'URL Blob. `ServiceImageDisplayMode` et la politique `service-image-policy.ts` sont conservés.

### Base MariaDB : comment remplacer les fonctions propres à PostgreSQL

| PostgreSQL aujourd'hui                                                                                   | Remplacement MariaDB                                                                                                                                                                                                                                                                                                                                                                                                                                                            |
| -------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `EXCLUDE USING GIST` `appointment_no_confirmed_overlap`                                                  | Il n'y a qu'une praticienne, donc **un verrou global de réservation** suffit : chaque écriture qui touche un rendez-vous confirmé fait `SELECT … FOR UPDATE` sur la ligne singleton `booking_settings`, vérifie le chevauchement sur `occupiedStartsAt/EndsAt`, puis écrit. La dérogation admin (`admin_overlap_override`) est conservée. Un test PHPUnit et `bin/verify-concurrency.php` (portage de `prisma/verify-concurrency.ts`) vérifient deux réservations en parallèle. |
| Transactions `Serializable` + retry `P2034`                                                              | InnoDB `REPEATABLE READ` + verrou ci-dessus. Retry sur deadlock 1213 et sur timeout de verrou 1205 (`MAX_ATTEMPTS`).                                                                                                                                                                                                                                                                                                                                                            |
| Trigger `customer_identity_version_trigger`                                                              | Trigger MariaDB `BEFORE UPDATE` sur `customer` (droit vérifié sur Hostinger le 18.12.2026).                                                                                                                                                                                                                                                                                                                                                                                     |
| Triggers d'immuabilité de `audit_event`, de validation `package_session` et `linked_package_appointment` | Triggers MariaDB qui refusent l'écriture avec `SIGNAL SQLSTATE '45000'`, doublés d'invariants dans les services PHP pour des messages lisibles, testés.                                                                                                                                                                                                                                                                                                                         |
| `pg_trgm` + index GIN (recherche admin)                                                                  | `LIKE` sur colonnes normalisées (`customerSearchName`). Le volume reste faible.                                                                                                                                                                                                                                                                                                                                                                                                 |
| `tstzrange`, `timestamptz`                                                                               | `DATETIME(3)` en UTC (`SET time_zone = '+00:00'` à la connexion).                                                                                                                                                                                                                                                                                                                                                                                                               |
| `CHECK`, enums Prisma                                                                                    | `CHECK` (MariaDB ≥ 10.2) ; enums en `VARCHAR` + `CHECK`, ou `ENUM`. On garde les valeurs mortes (`MERGED`, `DAILY_DIGEST`) pour importer l'historique.                                                                                                                                                                                                                                                                                                                          |

Les 18 modèles de `prisma/schema.prisma` sont traduits en `api/migrations/0001_initial.sql`. La règle des suppressions en deux releases est maintenue : les migrations tournent dans `remote-release.sh` **avant** la publication.

### E-mails (SMTP Hostinger)

- `api/src/Email/Templates.php` porte les 9 gabarits de `lib/email/templates.ts` (texte et HTML), avec des tests d'instantané. Les pièces jointes `.ics` viennent de `attachments.ts`.
- La **file d'envoi** est la table `email_delivery` (statut `PENDING`). Après la réponse HTTP (`litespeed_finish_request()` ou `fastcgi_finish_request()`), PHP tente l'envoi. `bin/cron.php outbox`, lancé toutes les 5 min, reprend les `PENDING`/`FAILED` sans dépasser 10/min et 100/jour. Une réservation n'attend jamais le SMTP. Les règles `isResendableKind` et de déduplication des rappels sont conservées.
- DNS chez Hostinger : SPF, DKIM et DMARC pour la boîte Hostinger. Les enregistrements Resend sont supprimés après la bascule.

### Crons (hPanel, en ligne de commande, sans HTTP ni `CRON_SECRET`)

- `0 7 * * *` → `php api/bin/cron.php reminders` ; `0 18 * * 0` → `weekly-digest` (calcul par clés de date locales, comme aujourd'hui) ;
- `*/5 * * * *` → `outbox` ; `0 2 * * *` → `publish` (voir rebuild) ;
- `30 2 * * *` → `backup` : copie SQL compressée, écrite en PHP (l'hébergement désactive `proc_open`, donc pas de `mysqldump`), dans un dossier privé hors `public_html`, avec 14 jours de rotation. Il remplace `scripts/backup-local.sh`, et les sauvegardes Hostinger du plan Premium sont hebdomadaires (à confirmer en phase 0).

### Rebuild automatique après modification du catalogue

1. Les mutations du catalogue, des forfaits, des horaires et des réglages publics posent `publish_requested_at` (ligne singleton).
2. `cron.php publish` déclenche une seule fois `POST /repos/henchoznoe/Arbeaute/actions/workflows/ci.yml/dispatches` (ref `main`) si la demande est plus récente que le dernier envoi. Cela regroupe une rafale de modifications en un seul build. Le jeton GitHub est **fine-grained**, limité à ce dépôt et à « Actions: write », et stocké dans `api/.env` sur le serveur.
3. Le job de déploiement a déjà `concurrency: hostinger-production`. Le build lit `https://arbeaute-bulle.ch/api/public/catalog`.
4. Dans l'admin, une ligne discrète indique « Mise en ligne en cours… / Site à jour », lue depuis la ligne singleton. Le libellé suit `docs/vocabulaire.md`.

### CI/CD et versions (repris de Caramel, plus semantic-release)

- `.github/workflows/ci.yml`, sur PR et `main` : `pnpm check:com` (biome, knip, typecheck, vitest, build, verify-build), puis `composer check` (lint, PHPStan, PHPUnit contre MariaDB en conteneur), puis la recette Apache + Mailpit (`scripts/smoke.mjs`), puis le test de déploiement/rollback en fixture (`scripts/test-deploy.sh`).
- Sur `main` : paquet `dist/hostinger` (statique + `api/` sans dev + migrations), déploiement SSH (`deploy.sh` → `remote-release.sh` : préflight, sauvegarde, **migrations**, publication ordonnée, conservation de `api/.env`, `media/uploads`, `storage/`), contrôle (`check-deployment.sh`), puis **semantic-release** (`.releaserc.json` actuel, PR titles Conventional Commits via `pr-title.yml`).
- Secrets de l'environnement GitHub `production` : `HOSTINGER_HOST`, `USER`, `SSH_KEY`, `KNOWN_HOSTS`, `DEPLOY_PATH`.
- Toujours **aucun e2e navigateur** (règle du projet actuel). `smoke.mjs` ne fait que des requêtes HTTP.

## Étapes

0. **Prérequis Hostinger** (Arzu achète, Noé configure)
   - Premium acheté au nom d'Arzu, domaine rattaché, SSL, clé SSH de déploiement dédiée, empreinte du serveur vérifiée. Dans hPanel : PHP 8.5, version de MariaDB et droit `CREATE TRIGGER` (test sur une table jetable), crons, boîte `noreply@` créée, test SMTP, débit d'envoi relevé.
1. **Socle du nouveau dépôt** : structure Caramel, docker compose (mariadb, mailpit), Biome, knip, PHPStan, CI, `AGENTS.md` adapté (CLAUDE.md en lien symbolique), en français.
2. **Schéma et domaine PHP** : `0001_initial.sql`, repositories PDO, portage du moteur de créneaux, de `time.ts`, des demandes de dernière minute et des forfaits, avec les tests PHPUnit traduits de `tests/reservation`, `tests/packages` et `tests/admin`.
3. **API publique** : catalogue, créneaux, réservation, demandes, espace client (session, lien de connexion, déplacer/annuler), contact.
4. **Frontend public** : pages prérendues et SEO, tunnel `/reservation`, `/mes-rendez-vous`, PWA.
5. **Admin** : connexion, puis les ~30 écrans de `app/admin/*`, écran par écran, avec les endpoints correspondants. Upload d'images.
6. **E-mails, crons, file d'envoi, publication automatique, sauvegardes.**
7. **Scripts de migration des données** (à usage unique, `scripts/migrate-from-neon.ts`) : lecture de Neon prod en lecture seule, transformation (UTC, enums, URLs d'images), export SQL importé par SSH, contrôle des comptes de lignes et de sommes (rendez-vous, montants, crédits de forfaits). Téléchargement de tous les objets Vercel Blob vers `media/uploads/`, avec réécriture des chemins.
8. **Recette sur le domaine temporaire Hostinger** avec une copie de la prod (2e base) : parcours de réservation, déplacement, annulation, demande tardive, forfaits, chaque écran admin, e-mails reçus en vrai, crons lancés à la main, rebuild déclenché par une modification du catalogue.
9. **Bascule** (créneau calme, par exemple un dimanche soir)
   - J-2 : TTL DNS à 300 s. **`www.arbeaute-bulle.ch` reste l'adresse canonique** (celle qu'indexe Google) : le CNAME `www` et l'A `@` passent tous deux sur Hostinger, le domaine nu redirige vers `www`.
   - Le jour J : réservation en ligne coupée sur Vercel (`lateRequestsEnabled` coupé, et horizon ou exception « fermé » pour bloquer les nouvelles réservations), export final, import, vérifications, bascule de l'enregistrement A vers Hostinger, SSL, test réel, Search Console (sitemap re-soumis).
   - Les secrets de session sont repris à l'identique, et les URLs publiques et de liens d'e-mails restent les mêmes.
10. **Démantèlement Vercel** (après 2 à 4 semaines de recul) : dump final de Neon archivé, puis suppression du domaine du projet Vercel, du projet `arbeaute-bulle`, des bases Neon `arbeaute-db-prod` et `-preview`, du store Blob et de l'intégration Resend. Ancien dépôt archivé.

## Fichiers de référence à réutiliser

- `Lecaramelartisanal/` : `.github/workflows/ci.yml`, `scripts/deploy.sh`, `remote-release.sh`, `rollback.sh`, `check-deployment.sh`, `deployment-target.sh`, `test-deploy.sh`, `package.ts`, `media.ts`, `seo.ts`, `verify-build.ts`, `smoke.mjs`, `public/.htaccess`, `docker/*`, `compose.yaml`, `docs/deployment.md`.
- `Arbeaute/` : `prisma/schema.prisma` et `prisma/migrations/*` (contraintes à reproduire), `lib/reservation/*`, `lib/admin/*`, `lib/packages/*`, `lib/email/templates.ts`, `lib/core/session.ts`, `lib/config/seo.ts`, `lib/config/pwa.ts`, `app/sitemap.ts`, `app/robots.ts`, les en-têtes de `next.config.ts`, `tests/**` (spécification), `docs/vocabulaire.md`, `SECURITY.md`, `.releaserc.json`, `.github/workflows/pr-title.yml`.

## Vérification

- `pnpm check:com` et `composer check` au vert en CI à chaque PR.
- PHPUnit : parité avec les tests Vitest actuels (créneaux, fuseau, demandes tardives, forfaits, sessions, gabarits d'e-mails). `bin/verify-concurrency.php` contre MariaDB locale : deux réservations simultanées sur le même créneau donnent une seule réussite.
- `smoke.mjs` sur le preview Apache + Mailpit : routes directes, 404 réels, redirections canoniques, PHP protégé, réservation de bout en bout par HTTP, e-mails reçus dans Mailpit, rate limit.
- Build : chaque page publique et chaque soin existe en HTML avec titre, description, canonical, OG et JSON-LD (contrôle cheerio dans `verify-build.ts`). `sitemap.xml` complet. Budgets JS respectés.
- Migration des données : comptes et sommes identiques entre Neon et MariaDB, et contrôle par échantillon dans l'admin.
- Après bascule : Lighthouse SEO et performance sur l'accueil et un soin, aperçu WhatsApp d'une URL de soin, Search Console sans erreurs, premier rappel et premier bilan hebdomadaire vérifiés dans les journaux cron hPanel et dans `/admin/emails`.

## Risques à garder en tête

- **Ampleur** : ~46 000 lignes à réécrire. L'admin (~30 écrans) représente la plus grosse partie et la plus longue.
- La disparition de la contrainte d'exclusion déplace la garantie anti double réservation dans le code PHP (verrou global). Elle doit être testée en concurrence réelle.
- Le quota SMTP de Hostinger est bas. La file d'envoi reporte ce qui dépasse sans rien perdre.

- Le rebuild automatique dépend de GitHub Actions sur le compte de Noé (2 000 min/mois en dépôt privé, environ 5 min par build).

## Questions ouvertes (phase 0)

- [x] Arzu a acheté Hostinger Premium, et Noé a accès à hPanel.
- [x] PHP 8.5.14 disponible, binaire en ligne de commande : `/usr/bin/php`.
- [x] MariaDB 12.3.4 (binlog actif), `CREATE TRIGGER` autorisé. Image locale alignée.
- [x] Débit d'envoi SMTP : 100 e-mails par jour. Boîte `noreply@arbeaute-bulle.ch` créée, DNS mail (MX, SPF, DKIM, DMARC) posés par Hostinger.
- [x] Crons hPanel réglables à la minute. Sauvegardes hebdomadaires, 7 semaines : la sauvegarde nocturne `cron.php backup` reste nécessaire.
- [ ] Prix en CHF confirmés sur hostinger.ch.

## Avancement

- [x] **Phase 1 — socle** : React Router v8 prérendu (`/`, `/404`), API Slim 4 avec `GET /api/health`, PHPStan au niveau max, PHPUnit, pile Docker (MariaDB 12.3.4, Mailpit, preview Apache), `.htaccess` racine, `scripts/smoke.mjs`, CI avec semantic-release sur `main`. Le job de déploiement SSH attend la phase 0.
- [x] Phase 0 — prérequis Hostinger relevés. Site de recette : domaine temporaire `*.hostingersite.com`.
- [x] Déploiement SSH : scripts, fixture et job CI (voir [deployment.md](deployment.md)). Il reste à créer la clé de déploiement, `api/.env` sur le serveur et l'environnement GitHub `production`.
- [x] **Phase 2a — schéma et moteur** : `0001_initial.sql` (18 tables, 9 triggers dont l'anti-chevauchement verrouillé), migrateur appliqué au déploiement, `LocalTime` (port de `time.ts`) et moteur de créneaux (port d'`availability.ts`) avec leurs tests Vitest traduits, chargeur PDO à 4 requêtes, test de concurrence à deux connexions. 63 tests PHPUnit, dont 16 contre MariaDB.
- [x] **Phase 2b — domaine** : identité (regex de Zod, libphonenumber), clients par adresse, réglages et horaires, Realdeals, limite de débit, réservation/déplacement/annulation sous verrou, demandes de dernière minute (création, acceptation, refus, retrait, péremption), forfaits (vente, séances, jalons, forfaits utilisables). 116 tests PHPUnit, dont 54 contre MariaDB.
- [x] **Phase 3 — API publique** : catalogue, créneaux, réservation, demandes, forfaits, espace client et lien des e-mails, sessions compatibles avec la version Next.js, contrôle d'origine, limites de tentatives. Contrat dans [api.md](api.md). 145 tests PHPUnit, dont 29 requêtes HTTP de bout en bout.
- [x] Adresse canonique corrigée : **`https://www.arbeaute-bulle.ch`**, comme aujourd'hui ; le domaine nu redirige vers `www`.
- [x] **Phase 4a — vitrine** : système visuel et composants repris tels quels (Fontsource à la place de next/font, `Link`/`Image` de remplacement), accueil, prestations, une page par soin, forfaits, institut, contact, pages légales (hébergeur et prestataires réécrits pour Hostinger), hors ligne, 404 ; prérendu complet depuis le catalogue figé au build ; mêmes titres, descriptions, canoniques et JSON-LD que la production ; sitemap, robots et manifestes générés. Rendu vérifié à l'identique dans le navigateur.
- [x] **Phase 4b — tunnel de réservation** : les quatre assistants (soin, forfait, séance de forfait, demande de dernière minute) repris tels quels, branchés sur l'API par des modules client aux mêmes signatures que les actions serveur ; `/reservation` prérendue (squelette, comme avant), catalogue et bornes relus au chargement ; parcours complet vérifié dans le navigateur jusqu'à l'enregistrement en base. Correctif du contrôle d'origine (le port était ignoré). Budgets JavaScript et images vérifiés à chaque build. 97 tests Vitest.
- [x] **Phase 4c — « Mes rendez-vous » et PWA** : écran repris tel quel, alimenté par `GET /api/me` dans un `clientLoader` (squelette pendant le chargement), cartes rafraîchies après chaque changement ; connexion par adresse et par le lien des e-mails, déplacement, annulation, retrait, déconnexion vérifiés dans le navigateur. Manifestes, service worker (sans cache HTTP) et page hors ligne en place ; tests du service worker et de l'installation repris. 110 tests Vitest.
- [x] **Phase 5 — administration**, découpée en six étapes :
  - [x] **5a — connexion, coquille et agenda** : connexion de l'institut (5 essais par quart d'heure, mot de passe comparé tel quel), coquille avec navigation, compteur « À traiter » et manifeste admin, agenda semaine et journée, chiffres de la semaine, fiche d'un rendez-vous, absence et rétablissement, bon Realdeals. Superpositions portées en PHP. Routes admin réduites au chargement des données (l'écran se charge à part) pour ne pas alourdir les pages publiques. Vérifié dans le navigateur, ordinateur et téléphone. 160 tests PHPUnit, 168 tests Vitest.
  - [x] **5b — rendez-vous et « À traiter »** : formulaire repris tel quel (ajout, modification, duplication, séance de forfait, répétitions vérifiées puis créées en bloc, recherche de client par nom, adresse ou numéro), annulation, déplacement vers les heures proposées (même jour d'abord), superpositions assumées et leur écran, demandes de dernière minute acceptées ou refusées avec un mot, page « À traiter ». Vérifié dans le navigateur ; les répétitions sont couvertes par les tests de l'API. 172 tests PHPUnit.
  - [x] **5c — horaires et réglages** : semaine habituelle, jours particuliers (fermetures, ouvertures, vacances, horaires recopiés) par périodes de 180 jours au plus, page Réglages, jours affichés par l'agenda, règles de réservation. Vérifié dans le navigateur, y compris l'effet sur les heures proposées au public. 177 tests PHPUnit, 187 tests Vitest. Les horaires du pied de page et du JSON-LD suivront par la publication automatique (5e).
  - [x] **5d — recherche, fiches et forfaits vendus** : recherche de rendez-vous (filtres) et de personnes, fiche cliente (historique, visites, soin habituel, coordonnées réalignées sur les rendez-vous à venir), ouverture d'un forfait, séances planifiées (une ou en série), rattachées, détachées, comptées ou rendues, paiement, prolongation, annulation. Vérifié dans le navigateur, y compris les séances de forfait et les répétitions restées non cliquées en 5b. 183 tests PHPUnit, 188 tests Vitest.
  - [x] **5e — catalogue et publication** : groupes, prestations (création, modification, duplication, ordre, mise de côté, suppression si jamais réservée), forfaits proposés, photos préparées en WebP par GD (quatre largeurs, `srcset`), formulaires de consentement PDF, publication automatique et son état dans l'administration. Écrans à quatre routes (création et modification partagent la fiche). Vérifié dans le navigateur : création d'un soin, envoi d'une photo et d'un PDF, suppression avec effacement des fichiers, forfait créé et déplacé. 189 tests PHPUnit, 188 tests Vitest ; accueil à 458 Kio sur 460.
  - [x] **5f — activité, données et aide** : fil « Activité » par sujet (appariement du journal et de l'activité porté en SQL MariaDB, y compris pour les lignes importées sans lien), téléchargements CSV (rendez-vous, relevé annuel, clients, catalogue, forfaits, séances), effacement des coordonnées avec phrase de confirmation, aide rapide. Vérifié dans le navigateur. 193 tests PHPUnit, 191 tests Vitest ; accueil à 459 Kio sur 460.
  - L'écran « E-mails envoyés », le renvoi et l'état des e-mails sur un rendez-vous passent en phase 6 : ils dépendent des gabarits, de la file SMTP et du quota Hostinger, qui remplacent les messages et limites propres à Resend.

- [x] **Phase 6 — e-mails, crons et sauvegardes** : les neuf gabarits portés en PHP (texte et HTML, `.ics` joint), file d'envoi dans `email_delivery` (corps gardé le temps de l'envoi seulement), envoi par PHPMailer sur le SMTP Hostinger après la réponse HTTP, débit plafonné (10 par minute, 100 par jour) avec deux reprises, rappels de la veille et bilan du dimanche dédupliqués, contexte du forfait retrouvé pour tous les messages (administration comprise), écran « E-mails envoyés », renvoi et état sur la fiche d'un rendez-vous, sauvegarde nocturne gardée 14 jours hors du web. Vérifié de bout en bout avec Mailpit : réservation, rappels, bilan, renvoi d'un échec. 209 tests PHPUnit (dont un envoi SMTP réel vers Mailpit), 193 tests Vitest.

- [x] **Phase 7 — outil d'import** : `bin/import-export.php` lit Neon dans une transaction en lecture seule (instantané cohérent), convertit les valeurs pour MariaDB et prépare les fichiers de Vercel Blob comme un envoi de l'administration ; `bin/import-apply.php` charge le tout dans une transaction, vérifie les clés, compare comptes et sommes à l'export et annule tout au moindre écart. Répété sur la base PostgreSQL locale de la version Vercel : 30 rendez-vous, 17 clientes, 34 soins, 64 événements du journal, 31 photos sur 32 récupérées depuis Blob (la 32e n'y existe pas) ; contrôles identiques, écrans et photos vérifiés dans un preview branché sur la base importée. 212 tests PHPUnit.

### Crons à créer dans hPanel (phase 8)

Commande de base : `/usr/bin/php /home/<utilisateur>/domains/arbeaute-bulle.ch/public_html/api/bin/cron.php <tâche>`. Les horaires sont ceux du serveur ; chaque tâche raisonne en dates suisses et ne dépend d'aucune minute exacte.

| Fréquence     | Tâche           | Rôle                                                                        |
| ------------- | --------------- | --------------------------------------------------------------------------- |
| `*/5 * * * *` | `outbox`        | Envoie ce qui attend (débit, reprise après échec)                           |
| `0 2 * * *`   | `publish`       | La nuit, refait les pages prérendues si le catalogue a changé               |
| `0 7 * * *`   | `reminders`     | Rappels, deux jours ouvrables avant puis la veille (heure UTC : 8 h ou 9 h) |
| `0 18 * * 0`  | `weekly-digest` | Bilan de la semaine pour Arzu                                               |
| `30 1 * * *`  | `backup`        | Copie de la base dans `domains/<domaine>/backups`, 14 jours                 |

Variables à remplir dans `api/.env` : `MAIL_HOST`, `MAIL_PORT`, `MAIL_USER`, `MAIL_PASSWORD`, `MAIL_FROM`, `ADMIN_NOTIFICATION_EMAIL` (et, si hPanel annonce d'autres plafonds, `MAIL_DAILY_LIMIT` et `MAIL_PER_MINUTE`). Restaurer une sauvegarde, toujours dans une base à part : `gunzip -c <archive>.sql.gz | mariadb -u <utilisateur> -p <base>`.

À vérifier en recette : SPF/DKIM/DMARC de la boîte d'envoi (test sur mail-tester).

## Publication automatique

**Les visiteurs n'attendent rien.** Les pages publiques sont prérendues, puis
relisent `/api/public/catalog` à l'arrivée (`src/lib/catalog/live-catalog.ts`,
`clientLoader` de chaque page) : une modification d'Arzu s'y voit dès
l'enregistrement. Si l'API ne répond pas en cinq secondes, la page garde ce que
le build y a mis.

- Une prestation ajoutée dans la journée n'a pas encore de page prérendue :
  `.htaccess` confie son adresse à l'API, qui sert la coquille si elle existe,
  un vrai 404 sinon.
- Une prestation masquée affiche « Cette page n'existe pas » tout de suite ; le
  serveur ne répond 404 qu'après la nuit.
- `/sitemap.xml` est produit par l'API, toujours à jour.

**Les pages que Google lit sont refaites la nuit**, si quelque chose a changé :

1. Toute écriture qui se voit sur une page prérendue (groupe, prestation,
   forfait proposé, photo, horaires habituels, règles de réservation) pose
   `site_publication.requestedAt` dans sa transaction.
2. Le cron hPanel `0 2 * * *` (UTC : 3 h en hiver, 4 h en été) lance
   `php <public_html>/api/bin/cron.php publish`. La tâche n'agit qu'entre 2 h et
   6 h, heure suisse : garder l'horaire dans cette plage. Elle appelle `workflow_dispatch` sur `ci.yml`
   (ref `main`) avec `GITHUB_DISPATCH_TOKEN` (`api/.env`, jeton « fine-grained »
   limité au dépôt et à « Actions: write »). Sans jeton, rien n'est lancé et le
   cron le dit.
3. Le build lit `/api/public/catalog` (variable de dépôt `CATALOG_FROM_API=true`),
   dont `generatedAt` est écrit par `scripts/package.ts` dans
   `api/catalog-version.txt` (refusé en HTTP par `api/.htaccess`).
4. Après publication, `remote-release.sh` lance `cron.php published`. Un build
   lancé et jamais arrivé repart la nuit suivante ; GitHub prévient Noé d'un
   échec par e-mail.

À vérifier en recette (phase 8) : GD avec WebP dans le PHP de Hostinger
(`php -r 'var_dump(function_exists("imagewebp"));'`), sinon l'envoi d'une photo
est refusé avec un message clair. Les images importées de Vercel Blob (phase 7)
devront passer par le même `MediaStore` pour avoir leurs variantes.

## Recette

La liste complète, dans l'ordre, est dans [recette.md](recette.md).

Le déroulé du soir de la bascule est dans [bascule.md](bascule.md).

## Import des données (phases 8 et 9)

L'import se fait deux fois : sur la base de recette (phase 8), puis sur la base de production le soir de la bascule (phase 9), réservations en ligne coupées sur Vercel.

1. **Export, sur le poste de Noé** (le serveur n'a pas l'extension PostgreSQL). L'adresse Neon se colle dans le terminal, jamais dans un fichier du dépôt :

   ```bash
   read -rs NEON_DATABASE_URL && export NEON_DATABASE_URL
   docker compose run --rm -e NEON_DATABASE_URL api php bin/import-export.php storage/import-$(date +%Y%m%d-%H%M)
   ```

   Un fichier Blob introuvable arrête l'export (l'option `--drop-missing-media` n'existe que pour les répétitions sur une base de développement).

2. **Envoi vers le serveur**, hors de `public_html` :

   ```bash
   rsync -a -e 'ssh -p 65002' api/storage/import-<date>/ <utilisateur>@<hôte>:import-<date>/
   ```

3. **Chargement** :

   ```bash
   ssh -p 65002 <utilisateur>@<hôte> 'cd domains/arbeaute-bulle.ch/public_html/api && php bin/import-apply.php ~/import-<date>'
   ```

   `--replace` vide d'abord les tables (recette rejouée). Le chargement demande ensuite une mise en ligne : le catalogue importé est prérendu au build suivant.

4. **Nettoyage** : l'export contient des coordonnées de clientes. Supprimer `~/import-<date>` sur le serveur et `api/storage/import-<date>` sur le poste une fois les contrôles faits.
