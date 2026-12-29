# Deux accès à l'administration : Arzu et Noé

## Context

L'administration a un seul mot de passe : l'historique écrit « par l'institut », sans dire si c'est Arzu ou Noé. Le 24.12.2026, on avait préparé deux accès, puis gardé un seul mot de passe et écarté le journal des connexions (`docs/ameliorations.md`, « Déjà tranché »). **Cette décision est maintenant annulée.**

But : répondre à « qui a changé ce rendez-vous, et quand ? ».

Décidé avec Noé le 29.12.2026 :

- **prénom choisi dans une liste déroulante + mot de passe** à la connexion, un mot de passe chacun ;
- **mêmes droits** pour les deux, seul l'historique les distingue ;
- **connexions notées**, effacées après 90 jours, sans adresse IP.

## Ce que vous verrez

```text
Connexion                          Historique
Votre prénom                       Par : [Tous] [Arzu] [Noé] [Le site]
[ Choisissez…     ▾ ]              Sujet : [Tout] [Rendez-vous] … [Connexions]
Votre mot de passe
[ ••••••••••••• ]                  14:32  Rendez-vous déplacé, par Arzu
[ Se connecter ]                          Marie D., Soin du visage
                                          Ancien horaire → nouvel horaire
Réglages                           13:05  Rendez-vous déplacé, depuis le site
Se déconnecter (Arzu)              09:01  Connexion, par Noé (iPhone)
                                   08:47  4 essais ratés pour Arzu (Windows)
```

## Cas limites (ceux du 24.12, complétés)

| Cas                                             | Ce qui se passe                                                                                                                                                            |
| ----------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Anciennes lignes                                | Restent « par l'institut », sans deviner. Visibles dans « Tous », pas sous Arzu ni Noé                                                                                     |
| Sessions ouvertes aujourd'hui                   | Fermées à la mise en ligne : chacun se reconnecte une fois                                                                                                                 |
| Un mot de passe change                          | Toutes les sessions de cette personne se ferment, pas celles de l'autre (aujourd'hui, elles restent ouvertes 30 jours)                                                     |
| Un des deux mots de passe manque sur le serveur | Cette personne ne peut pas entrer, l'autre oui                                                                                                                             |
| Bon mot de passe, mauvais prénom dans la liste  | Refusé, avec le même message que pour un mot de passe faux                                                                                                                 |
| Essais ratés en rafale                          | Une seule ligne par personne et par quart d'heure, avec le nombre. La limite de 5 essais par quart d'heure et par adresse ne change pas ; au-delà, rien de plus n'est noté |
| Essai raté                                      | « Pour Arzu », jamais « par Arzu » : on ne sait pas qui a essayé                                                                                                           |
| Session expirée ou onglet fermé                 | Aucune déconnexion notée : seul le bouton « Se déconnecter » en écrit une                                                                                                  |
| Visite de plusieurs soins déplacée              | Toujours une seule ligne                                                                                                                                                   |
| Client qui change son rendez-vous               | « Depuis le site » : ses connexions ne sont pas notées                                                                                                                     |
| Recherche d'un client                           | Les connexions n'apparaissent pas                                                                                                                                          |
| Coordonnées effacées                            | L'historique ne contient toujours aucune coordonnée                                                                                                                        |
| Arzu oublie son mot de passe                    | Noé le remplace dans la configuration du serveur                                                                                                                           |

Limite à connaître : c'est fiable seulement si vous ne partagez pas vos mots de passe ni vos appareils connectés. Arzu et Noé connaissent aujourd'hui le mot de passe commun : **il faut deux nouveaux mots de passe**.

## Réalisation

Branche `feat/deux-acces-administration` depuis `main`, une PR. Tests écrits d'abord, tâche par tâche. Au début : copier ce plan dans `docs/superpowers/plans/2026-12-29-deux-acces-administration.md`.

### 1. Comptes et session (PHP)

- `api/src/Admin/AdminAccount.php` : enum `Arzu = 'arzu'`, `Noe = 'noe'`. Pas de table de comptes : deux personnes, configurées sur le serveur.
- `api/src/Config.php` : `adminPassword` devient `adminPasswordArzu` et `adminPasswordNoe` (`ADMIN_PASSWORD_ARZU`, `ADMIN_PASSWORD_NOE`), 12 caractères au moins comme aujourd'hui.
- `api/src/Http/Session/Sessions.php` : `withAdmin($response, $account)` et `admin($request): ?AdminAccount` ; `isAdmin` s'appuie dessus (utilisé aussi par `SiteVisitController`). Le format de `SessionToken` ne bouge pas : `subject` porte la personne, `version` une empreinte (HMAC, 32 bits) de son mot de passe. L'ancien `subject = 'admin'` est refusé.
- `AdminController::signIn` : reçoit `{ account, password }`, garde la comparaison en temps constant, la limite d'essais et le message unique. `GET /admin/session` renvoie aussi `account`.

### 2. Le prénom sur chaque action (PHP)

- `actorId` existe déjà dans `audit_event` et vaut toujours `'admin'` : il portera `arzu` ou `noe`.
- `Audit::actingAs(AdminAccount, callable)` retient la personne le temps de la requête, puis l'oublie (`finally`). Appelé par `AdminOnly` et par l'export CSV, qui est hors du groupe protégé.
- `Audit::write` remplace alors `'admin'` par la personne. Les quelque 45 écritures existantes ne changent pas, et une future ne pourra pas oublier le prénom. Sans personne connue, la ligne reste « l'institut ».
- Seule action de l'admin sans trace aujourd'hui : **écrire un message aux personnes d'une journée** (`AdminDayController::notify`). Ajouter une ligne « Message envoyé » par visite, sans copier le texte.

### 3. Journal des connexions

- Migration `0012_admin_accounts.sql`, additive : table `admin_sign_in` (`account`, `outcome` `SIGNED_IN`/`SIGNED_OUT`/`FAILED`, `device`, `attempts`, `createdAt`) et valeur `MESSAGE_SENT` dans `audit_event.action`. Table à part, car l'historique refuse tout effacement.
- `api/src/Admin/AdminSignIns.php` : écrire, regrouper les échecs, effacer après 90 jours. Appareil tiré du navigateur (iPhone, iPad, Android, Mac, Windows, autre) ; le texte brut n'est pas gardé.
- Une panne de ce journal ne bloque jamais la connexion.
- Effacement dans la tâche de nuit `cron.php backup`, avant la copie : aucun nouveau cron. Les sauvegardes déjà faites gardent leurs lignes jusqu'à leur propre rotation.

### 4. Historique (PHP et React)

- `AdminActivity.php` : `actorId` dans `activity_rows` ; filtres `all`, `arzu`, `noe`, `site` (une vieille adresse `actor=institute` affiche tout) ; union avec `admin_sign_in`, sujet `connections`.
- `src/lib/admin/activity.ts` : « par Arzu », « par Noé », « par l'institut », « depuis le site », et la mise en mots des connexions. `activity-list.tsx` et `screens/admin/activity.tsx` suivent.

### 5. Écrans

- `src/screens/admin/login.tsx` : une liste déroulante native « Votre prénom » (« Choisissez… », Arzu, Noé ; obligatoire, rien de présélectionné) et le mot de passe. Un champ `username` caché aide le téléphone à enregistrer les deux mots de passe séparément.
- `src/screens/admin/settings.tsx` : « Se déconnecter (Arzu) ».

### 6. Configuration et documents

- `compose.yaml`, `api/.env.example`, `ApiTestCase.php` et les tests qui se connectent.
- `docs/api.md`, `docs/recette.md`, `docs/vocabulaire.md` (auteur d'un changement), `docs/ameliorations.md` (sortir le point de « Déjà tranché », le noter fait), `docs/seo.md` (case « Valider la correction » à cocher, restée en attente), et la mémoire « un seul mot de passe admin ».

## Mise en ligne, dans cet ordre

1. **Avant de fusionner**, Noé ajoute dans `api/.env` sur le serveur deux nouveaux mots de passe, différents et d'au moins 12 caractères : `ADMIN_PASSWORD_ARZU` et `ADMIN_PASSWORD_NOE`. Il garde `ADMIN_PASSWORD` pour l'instant.
2. Fusion. La migration s'applique avant la publication, l'ancien code continue de marcher.
3. Arzu et Noé se reconnectent une fois.
4. Quelques jours plus tard, retirer `ADMIN_PASSWORD`, qui ne sert plus qu'à un retour arrière.

Si l'étape 1 est oubliée, personne n'entre dans l'admin ; ajouter les deux lignes suffit, sans nouvelle mise en ligne. Le site public n'est pas touché. Je ne vois ni ne saisis jamais ces mots de passe.

## Vérification

- PHPUnit : chaque personne entre avec le sien seulement ; ancien jeton refusé ; changer un mot de passe ferme ses sessions et pas les autres ; une action de chaque famille (rendez-vous, client, prestation, forfait, réglage, export) porte le bon prénom ; deux requêtes de suite par deux personnes ne se mélangent pas ; échecs regroupés ; effacement à 90 jours ; filtres et recherche.
- Vitest : mise en mots des auteurs et des connexions, anciennes lignes comprises.
- `pnpm check:com`, `pnpm api:check`, build avec les deux catalogues, contrôles HTTP sur l'aperçu Apache, `test-deploy.sh`.
- Dans le navigateur, en local, mobile et ordinateur : connexion d'Arzu puis de Noé, un rendez-vous déplacé par chacun, essais ratés, filtres, déconnexion.
- La PR liste ce que Noé doit tester et rappelle l'étape 1.

## Hors de ce travail

Droits différents, page de gestion des comptes, changement ou oubli de mot de passe en ligne, code par e-mail pour l'admin, connexions des clients, alerte lors d'une connexion.
