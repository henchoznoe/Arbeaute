# Recette sur Hostinger (phase 8)

La recette se fait sur le **domaine temporaire** Hostinger (`<x>.hostingersite.com`), avec une **copie de la production**. Le site Vercel reste en service et intact pendant toute la phase.

Les étapes sont dans l'ordre. Celles marquées **Noé** demandent un accès que l'agent n'a pas (hPanel, clé privée, mots de passe, adresse Neon) ; les autres se font ensemble.

## A. Préparer Hostinger (Noé)

1. **Domaine temporaire.** Relever son adresse dans hPanel → Sites web, et vérifier que son certificat SSL est actif (`https://<x>.hostingersite.com` s'ouvre sans alerte).
2. **Base de recette.** hPanel → Bases de données → créer une base et son utilisateur (par exemple `…_recette`). Noter le nom, l'utilisateur et le mot de passe.
3. **Boîte d'envoi.** hPanel → E-mails : la boîte `noreply@arbeaute-bulle.ch` existe (phase 0). Les enregistrements SPF et DKIM de Hostinger peuvent être ajoutés dès maintenant dans le DNS du domaine : ce sont des TXT, qui ne touchent ni le site ni les e-mails de Resend (sous-domaine `send`). Sans eux, les messages de recette risquent d'arriver en indésirables.
4. **Clé SSH de déploiement et empreinte du serveur** : `docs/deployment.md`, étapes 1 et 2.
5. **`api/.env` sur le serveur** (`docs/deployment.md`, étape 3), à partir de `api/.env.example`, avec ces valeurs de recette :

   | Variable                                                                                       | Valeur en recette                                                                                             |
   | ---------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------- |
   | `APP_ENV`                                                                                      | `production`                                                                                                  |
   | `SITE_ORIGIN`                                                                                  | `https://<x>.hostingersite.com`                                                                               |
   | `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`                                      | la base de l'étape 2                                                                                          |
   | `ADMIN_PASSWORD_ARZU`, `ADMIN_PASSWORD_NOE`, `ADMIN_SESSION_SECRET`, `CUSTOMER_SESSION_SECRET` | **valeurs propres à la recette** (`openssl rand -base64 32`) ; celles de Vercel ne servent qu'à la bascule    |
   | `MAIL_HOST`, `MAIL_PORT`, `MAIL_USER`, `MAIL_PASSWORD`, `MAIL_FROM`                            | la boîte `noreply@`                                                                                           |
   | `MAIL_REDIRECT_TO`                                                                             | **ton adresse** : la base est une copie de la production, aucun message ne doit partir chez une vraie cliente |
   | `ADMIN_NOTIFICATION_EMAIL`                                                                     | ton adresse aussi (pas celle d'Arzu pendant la recette)                                                       |
   | `GITHUB_DISPATCH_TOKEN`                                                                        | à l'étape D                                                                                                   |

6. **Environnement GitHub `production`**, secrets et variables : `docs/deployment.md`, étape 4. `HOSTINGER_DEPLOY_PATH` vaut `/home/<utilisateur>/domains/<x>.hostingersite.com/public_html`, `HOSTINGER_SITE_ORIGIN` vaut `https://<x>.hostingersite.com`, et `CATALOG_FROM_API` vaut `false` pour le premier déploiement.

## B. Premier déploiement (ensemble, sur ton accord)

7. Fusion de la PR `develop` → `main`. La CI complète tourne, puis le job « Déploiement Hostinger » publie et contrôle le site (pages, 404, `/api/health`, `/api/.env` refusé). Les migrations créent les tables dans la base de recette.
8. Contrôle : la page d'accueil s'affiche avec le catalogue de l'instantané (sans photos), `/admin/login` accepte les deux mots de passe de recette.

## C. Données de production (Noé, puis ensemble)

9. **Export** depuis Neon, sur ton poste : `docs/migration-hostinger.md`, « Import des données », étape 1. L'export est en lecture seule ; Vercel n'est pas touché.
10. **Envoi et chargement** sur le serveur (étapes 2 et 3). Le rapport doit dire « Contrôles identiques à l'export ».
11. `gh variable set CATALOG_FROM_API --body true`, puis relancer le workflow sur `main` (`gh workflow run ci.yml --ref main`) : les pages sont reconstruites avec le vrai catalogue et les photos importées.
12. Supprimer l'export sur le serveur et sur le poste (il contient des coordonnées).

## D. Tâches planifiées et publication automatique (Noé)

13. Jeton GitHub « fine-grained » : dépôt `henchoznoe/Arbeaute` seulement, permission « Actions : Read and write ». Le mettre dans `GITHUB_DISPATCH_TOKEN` de `api/.env`.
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
- [ ] Demande laissée sans réponse : e-mail « Demande sans réponse » 30 minutes avant l'heure demandée, au passage suivant de `outbox` ; elle n'est plus acceptable.
- [ ] Achat d'un forfait avec son premier rendez-vous, puis une séance depuis « Utiliser mon forfait ».
- [ ] Un bon Realdeals sur un soin qui l'accepte.

**Plusieurs soins et plusieurs dates** (à 375 px et sur ordinateur)

- [ ] « Ajouter un autre soin », jusqu'à trois : les heures proposées laissent place à la durée totale, le bouton disparaît au troisième, la relecture donne l'heure de chaque soin.
- [ ] Retirer un soin ou en ajouter un après avoir choisi l'heure : l'heure est oubliée, il faut la rechoisir.
- [ ] « Ajouter une autre date », jusqu'à quatre : les dates sont triées, chacune se modifie ou se retire, une heure déjà choisie n'est plus proposée.
- [ ] Confirmer deux dates : un seul e-mail, un `.ics` à deux événements ; à l'écran, « Apple, Outlook ou autre », « Copier les détails » et « Enregistrer en PDF » reprennent les deux dates, sans bouton Google Agenda.
- [ ] Faire prendre une des heures ailleurs avant de confirmer : retour au calendrier de cette date avec le message, les autres dates et les coordonnées sont gardées, rien n'est réservé.
- [ ] Un bon Realdeals sur un seul des soins : la mention reste sur ce soin, la relecture annonce le prix « et bon Realdeals ».
- [ ] Un soin compris dans un forfait actif, parmi plusieurs : « Retirer ce soin » ou le lien vers le forfait ; « Continuer » attend.
- [ ] Une heure sur demande : un seul soin et une seule date, pas de bouton d'ajout.
- [ ] Réserver un seul soin à une seule date : mêmes étapes, même écran final et même e-mail qu'avant.

**Mes rendez-vous, avec plusieurs soins**

- [ ] Une carte par date, avec chaque soin, son heure et son prix.
- [ ] « Déplacer » : tous les soins suivent la nouvelle heure ; une autre date de la même réservation ne bouge pas.
- [ ] « Annuler » propose tout le rendez-vous ou un soin ; la confirmation dit ce qui est gardé et la nouvelle heure d'arrivée. « Ne rien annuler » ne change rien.
- [ ] Après l'annulation du soin du milieu, « Déplacer » à la même heure d'arrivée resserre les soins restants.

**Administration** (comparer avec la production Vercel sur quelques fiches)

- [ ] Agenda semaine et jour : les rendez-vous importés sont là, aux bonnes heures.
- [ ] Une fiche de rendez-vous importé, une fiche client (historique, visites), un forfait vendu (séances, échéance).
- [ ] Créer, modifier, déplacer, annuler un rendez-vous ; une répétition. Les e-mails arrivent chez toi, avec `[Recette → …]` dans l'objet.
- [ ] Horaires : une fermeture ; elle retire bien les heures du tunnel.
- [ ] Prestations : modifier un prix, envoyer une photo ; le site affiche le nouveau prix dès qu’on le recharge.
- [ ] Historique, Fichiers et sauvegardes (un téléchargement de chaque type), E-mails envoyés.

**Administration, avec plusieurs soins**

- [ ] Agenda semaine et jour : un fil relie les soins d'une même date ; le bilan compte cette date pour un rendez-vous.
- [ ] Fiche d'un soin : « Dans la même visite » liste les autres.
- [ ] Annuler ou noter une absence : « Toute la visite » est cochée ; « Ce soin seulement » laisse les autres. Une annulation envoie un seul e-mail, une absence aucun.
- [ ] Déplacer : « Toute la visite » par défaut ; changer de portée efface l'heure choisie.
- [ ] Corriger le téléphone d'un second soin qui ne commence pas au quart d'heure (14:20 par exemple) : enregistré sans refus d'heure.

**Mesure du site (PostHog)**, avec une identité inventée

- [ ] Sans répondre à la bannière : ni cookie ni stockage, et les événements arrivent dans PostHog.
- [ ] Accepter, réserver jusqu'au bout avec un nom, une adresse, un numéro et un commentaire inventés : les chercher dans les événements et dans l'enregistrement. **Rien ne doit apparaître** ; sinon, retirer `POSTHOG_TOKEN` et relancer la CI.
- [ ] En étant enregistré, ouvrir « Mes rendez-vous », puis la réservation d'une séance de forfait, puis revenir : rien de ces pages, l'enregistrement reprend.
- [ ] « Enregistrement des visites » en bas de page, puis « Refuser » : plus d'enregistrement, les clics anonymes arrivent toujours.
- [ ] Se connecter à l'administration, revenir sur l'accueil : seules les erreurs partent.
- [ ] À 375 px, bannière fermée puis dépliée, étape « Date » : « Continuer » se voit et répond.

**Tâches planifiées** (lancées à la main par SSH, puis vérifiées dans les journaux des crons)

- [ ] `outbox`, `reminders` (rappels redirigés vers toi), `weekly-digest`, `backup` (archive dans `domains/<x>.hostingersite.com/backups`), `publish`.
- [ ] `reminders` avec une visite de deux soins prévue le lendemain : un seul message « À demain », qui liste les deux soins ; relancée, la tâche n'en prépare pas d'autre.

**Délivrabilité**

- [ ] Un message envoyé à mail-tester.com obtient au moins 9/10 (SPF, DKIM, DMARC).

Quand tout est coché : préparation de la bascule (phase 9).
