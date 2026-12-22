# Recette sur Hostinger (phase 8)

La recette se fait sur le **domaine temporaire** Hostinger (`<x>.hostingersite.com`), avec une **copie de la production**. Le site Vercel reste en service et intact pendant toute la phase.

Les étapes sont dans l'ordre. Celles marquées **Noé** demandent un accès que l'agent n'a pas (hPanel, clé privée, mots de passe, adresse Neon) ; les autres se font ensemble.

## A. Préparer Hostinger (Noé)

1. **Domaine temporaire.** Relever son adresse dans hPanel → Sites web, et vérifier que son certificat SSL est actif (`https://<x>.hostingersite.com` s'ouvre sans alerte).
2. **Base de recette.** hPanel → Bases de données → créer une base et son utilisateur (par exemple `…_recette`). Noter le nom, l'utilisateur et le mot de passe.
3. **Boîte d'envoi.** hPanel → E-mails : la boîte `noreply@arbeaute-bulle.ch` existe (phase 0). Les enregistrements SPF et DKIM de Hostinger peuvent être ajoutés dès maintenant dans le DNS du domaine : ce sont des TXT, qui ne touchent ni le site ni les e-mails de Resend (sous-domaine `send`). Sans eux, les messages de recette risquent d'arriver en indésirables.
4. **Clé SSH de déploiement et empreinte du serveur** : `docs/deployment.md`, étapes 1 et 2.
5. **`api/.env` sur le serveur** (`docs/deployment.md`, étape 3), à partir de `api/.env.example`, avec ces valeurs de recette :

   | Variable                                                            | Valeur en recette                                                                                             |
   | ------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------- |
   | `APP_ENV`                                                           | `production`                                                                                                  |
   | `SITE_ORIGIN`                                                       | `https://<x>.hostingersite.com`                                                                               |
   | `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`           | la base de l'étape 2                                                                                          |
   | `ADMIN_PASSWORD`, `ADMIN_SESSION_SECRET`, `CUSTOMER_SESSION_SECRET` | **valeurs propres à la recette** (`openssl rand -base64 32`) ; celles de Vercel ne servent qu'à la bascule    |
   | `MAIL_HOST`, `MAIL_PORT`, `MAIL_USER`, `MAIL_PASSWORD`, `MAIL_FROM` | la boîte `noreply@`                                                                                           |
   | `MAIL_REDIRECT_TO`                                                  | **ton adresse** : la base est une copie de la production, aucun message ne doit partir chez une vraie cliente |
   | `ADMIN_NOTIFICATION_EMAIL`                                          | ton adresse aussi (pas celle d'Arzu pendant la recette)                                                       |
   | `GITHUB_DISPATCH_TOKEN`                                             | à l'étape D                                                                                                   |

6. **Environnement GitHub `production`**, secrets et variables : `docs/deployment.md`, étape 4. `HOSTINGER_DEPLOY_PATH` vaut `/home/<utilisateur>/domains/<x>.hostingersite.com/public_html`, `HOSTINGER_SITE_ORIGIN` vaut `https://<x>.hostingersite.com`, et `CATALOG_FROM_API` vaut `false` pour le premier déploiement.

## B. Premier déploiement (ensemble, sur ton accord)

7. Fusion de la PR `develop` → `main`. La CI complète tourne, puis le job « Déploiement Hostinger » publie et contrôle le site (pages, 404, `/api/health`, `/api/.env` refusé). Les migrations créent les tables dans la base de recette.
8. Contrôle : la page d'accueil s'affiche avec le catalogue de l'instantané (sans photos), `/admin/login` accepte le mot de passe de recette.

## C. Données de production (Noé, puis ensemble)

9. **Export** depuis Neon, sur ton poste : `docs/migration-hostinger.md`, « Import des données », étape 1. L'export est en lecture seule ; Vercel n'est pas touché.
10. **Envoi et chargement** sur le serveur (étapes 2 et 3). Le rapport doit dire « Contrôles identiques à l'export ».
11. `gh variable set CATALOG_FROM_API --body true`, puis relancer le workflow sur `main` (`gh workflow run ci.yml --ref main`) : les pages sont reconstruites avec le vrai catalogue et les photos importées.
12. Supprimer l'export sur le serveur et sur le poste (il contient des coordonnées).

## D. Tâches planifiées et publication automatique (Noé)

13. Jeton GitHub « fine-grained » : dépôt `henchoznoe/ArbeauteV2` seulement, permission « Actions : Read and write ». Le mettre dans `GITHUB_DISPATCH_TOKEN` de `api/.env`.
14. Les cinq crons de `docs/migration-hostinger.md` (« Crons à créer dans hPanel »), avec le chemin du domaine temporaire.

## E. Parcours à vérifier

Chaque ligne se coche dans cette PR ou dans un fil dédié.

**Site public**

- [ ] Accueil, prestations, une page de soin, forfaits, institut, contact, pages légales : contenu, photos (net sur téléphone), horaires du pied de page.
- [ ] `robots.txt` fermé (domaine de recette), `sitemap.xml` complet, balises canoniques vers `https://www.arbeaute-bulle.ch`.
- [ ] Une adresse inconnue donne la vraie page 404.

**Réservation et espace client** (avec ta propre adresse e-mail)

- [ ] Réserver un soin : confirmation à l'écran, e-mail reçu (objet, `.ics`, lien « Déplacer ou annuler »).
- [ ] Le lien de l'e-mail ouvre « Mes rendez-vous » ; déplacer, puis annuler : deux e-mails.
- [ ] Demande de dernière minute (règle activée le temps du test) : accusé reçu, alerte reçue ; refus depuis l'administration : e-mail reçu.
- [ ] Achat d'un forfait avec son premier rendez-vous, puis une séance depuis « Utiliser mon forfait ».
- [ ] Un bon Realdeals sur un soin qui l'accepte.

**Administration** (comparer avec la production Vercel sur quelques fiches)

- [ ] Agenda semaine et jour : les rendez-vous importés sont là, aux bonnes heures.
- [ ] Une fiche de rendez-vous importé, une fiche client (historique, visites), un forfait vendu (séances, échéance).
- [ ] Créer, modifier, déplacer, annuler un rendez-vous ; une répétition. Les e-mails arrivent chez toi, avec `[Recette → …]` dans l'objet.
- [ ] Horaires : une fermeture ; elle retire bien les heures du tunnel.
- [ ] Prestations : modifier un prix, envoyer une photo ; « Le site les montrera dans quelques minutes » s’affiche, puis le site affiche le nouveau prix.
- [ ] Historique, Fichiers et sauvegardes (un téléchargement de chaque type), E-mails envoyés.

**Tâches planifiées** (lancées à la main par SSH, puis vérifiées dans les journaux des crons)

- [ ] `outbox`, `reminders` (rappels redirigés vers toi), `weekly-digest`, `backup` (archive dans `domains/<x>.hostingersite.com/backups`), `publish`.

**Délivrabilité**

- [ ] Un message envoyé à mail-tester.com obtient au moins 9/10 (SPF, DKIM, DMARC).

Quand tout est coché : préparation de la bascule (phase 9).
