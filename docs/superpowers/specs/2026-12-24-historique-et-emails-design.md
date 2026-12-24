# Historique et e-mails : retrouver qui a changé quoi, et ce qui est parti

Statut : validé par Noé le 24.12.2026, réalisé sur `feat/historique-et-emails`.

## Pourquoi

Noé et Arzu veulent une vraie trace, lisible directement dans l'administration.

**Réussi si**, sans demander à personne ni ouvrir la base, on répond à :

- « Ce rendez-vous a bougé : de quand à quand, et par l'institut ou depuis le
  site ? »
- « Quels e-mails ce client a-t-il reçus de nous, à quelle adresse et quand
  sont-ils partis ? »

**Raté si** la trace affirme plus que ce qu'on sait : un prénom deviné, un e-mail
« reçu » alors qu'il est seulement parti.

## Décidé avec Noé

- Un seul mot de passe pour l'administration. L'historique ne distingue donc pas
  Noé d'Arzu.
- Pas de journal des connexions ni des déconnexions.
- La page des e-mails est détaillée : qui, quoi, quand.
- L'objet suffit : le texte des messages reste effacé après l'envoi.

## Hors périmètre

- Comptes personnels, adresses IP, appareils.
- Connexions des clients à « Mes rendez-vous ».
- Savoir si un e-mail est arrivé ou a été ouvert.
- Relire le texte d'un ancien message.
- Regrouper les anciennes lignes de l'historique.

## Ce qui existe

« Réglages → Historique » montre déjà les créations, déplacements (ancien et
nouvel horaire), annulations, et les changements de clients, prestations,
forfaits, horaires et réglages. On ne peut trier que par sujet.

« Réglages → E-mails envoyés » montre les 25 derniers envois, sans suite ni
recherche. L'objet et l'heure de départ sont enregistrés mais pas affichés.

## Approches

| Approche                                     | Pour                                                          | Contre                                                    |
| -------------------------------------------- | ------------------------------------------------------------- | --------------------------------------------------------- |
| **A. Compléter les deux pages existantes**   | Les données sont déjà là, y compris le passé ; peu de nouveau | Deux pages, donc deux recherches                          |
| B. Un journal unique, rendez-vous et e-mails | Une seule liste                                               | Les rappels noieraient les déplacements ; tout à réécrire |
| C. A, plus le texte de chaque e-mail         | On relit le message exact                                     | Plus de données gardées, purge à prévoir                  |

C est écartée par Noé (« l'objet suffit »). A est choisie : Noé a
validé ce document.

## Page Historique

```text
Historique
[Rechercher un client]   Du [        ] au [        ]
Par   : [Tous] [L'institut] [Le site]
Sujet : [Tout] [Rendez-vous] [Demandes] [Clients] [Forfaits]
        [Prestations] [Horaires et réglages] [Téléchargements]

Jeudi 24 décembre
14:32  Rendez-vous déplacé, par l'institut
       Marie D., 2 soins
       Nouvel horaire : …
       Ancien horaire : …
```

- **Auteur.** « par l'institut » remplace « par vous » ; « depuis le site » reste.
  Ce dernier n'est pas une preuve d'identité : « Mes rendez-vous » s'ouvre avec
  l'adresse e-mail seule.
- **Recherche.** Nom, adresse ou téléphone, avec les règles de la page Clients.
  Elle retrouve les rendez-vous, demandes, forfaits et modifications de la
  personne, et les rendez-vous sans client lié d'après leur nom.
- **Dates.** Jour de l'action, pas du rendez-vous. Bornes comprises, heure de
  Bulle ; une borne seule suffit. Bornes invalides ou inversées : ignorées.
- Les filtres se combinent, vivent dans l'adresse de la page et survivent au
  changement de page. En changer un ramène à la première page.
- **Visite de plusieurs soins.** Un déplacement ou une annulation groupés
  forment une seule ligne, qui liste ses soins et leurs horaires. Si un seul soin
  de la visite est annulé, seul celui-ci est cité.
- **Nouvelles actions.** Téléchargement d'une liste (« Rendez-vous 2026 »), et
  renvoi d'un e-mail, rattaché au rendez-vous.
- Une note modifiée est signalée, jamais recopiée.

## Page E-mails envoyés

```text
E-mails envoyés                             12 aujourd'hui, 1 en attente
[Rechercher un nom ou une adresse]
[Tous] [Pas partis] [En attente] [Confirmations] [Changements]
[Rappels] [Demandes] [Pour l'institut]

Marie D.                                    Parti le 24 déc. à 14:32
marie@exemple.ch
Rendez-vous déplacé : jeu. 14 janv. à 15:30
Soin du visage                              Voir le rendez-vous
```

- Du plus récent au plus ancien, 25 par page. Les échecs ne passent plus devant ;
  l'avertissement en haut de page mène au filtre « Pas partis ».
- Chaque ligne montre le client (lien vers sa fiche), l'adresse **utilisée à
  l'époque**, l'objet, le soin, l'état et l'heure. L'objet porte la date annoncée
  alors ; elle peut différer de celle du rendez-vous aujourd'hui.
- « Parti » veut dire accepté par le serveur d'envoi. Une phrase le dit sous « En
  savoir plus », et rappelle que les refus tardifs arrivent dans la boîte d'envoi.
- **États :** En attente, Parti, Pas parti, et **Non envoyé** pour un rappel
  devenu faux (rendez-vous annulé, déplacé ou modifié).
- **Renvoi.** Le nouvel envoi est relié à l'ancien. L'ancien affiche « Renvoyé »,
  perd son bouton et ne compte plus parmi les échecs. Si le nouvel envoi échoue,
  c'est lui qui compte et qu'on renvoie.
- La fiche client gagne « E-mails » : les 5 derniers, et un lien vers la page
  filtrée sur cette personne.

## Règles et cas limites

- **Effacement des coordonnées.** Il couvre désormais les e-mails de la personne :
  adresse remplacée, erreur technique effacée (elle peut contenir l'adresse),
  messages encore en attente passés en « Non envoyé » et vidés.
- **L'historique est impossible à modifier.** On n'y écrit donc aucun nom, e-mail
  ni téléphone : ils sont lus dans les fiches au moment de l'affichage.
- **Anciens e-mails.** Ils sont reliés au client seulement quand l'adresse
  correspond sans ambiguïté. Sinon la ligne montre l'adresse seule.
- **Rendez-vous supprimé ou repris par quelqu'un d'autre.** L'e-mail reste au
  client à qui il a été envoyé.
- **Message destiné à l'institut** (demande reçue, bilan) : noté « Institut »,
  jamais rattaché au client.
- **Double clic sur « Renvoyer »** : un seul message part.

## Choix techniques

Ce sont mes choix, à corriger au besoin.

**Migration**, au prochain numéro libre, sans rien retirer :

- `email_delivery.customerId`, nullable, clé étrangère `ON DELETE SET NULL`, index
  `(customerId, createdAt)` ;
- `email_delivery.resendOfId`, nullable, indexé ;
- état `SKIPPED` ajouté à `email_delivery.status` ;
- `EXPORT` ajouté à `audit_event.entityType`, `DOWNLOADED` et `EMAIL_RESENT` à
  `audit_event.action` ;
- reprise de `customerId` pour les messages aux clients : d'abord par le
  rendez-vous si son adresse est celle du destinataire, sinon par l'adresse
  actuelle d'une fiche. Garder `updatedAt` tel quel : il règle les nouvelles
  tentatives.

**E-mails**

- `Outbox::queue` reçoit `customerId` : du rendez-vous, ou de la demande de
  dernière minute. Les messages à l'institut passent `null`.
- Un rappel périmé n'est plus supprimé : `SKIPPED`, corps vidé et
  `deduplicationKey` à `NULL`. Libérer la clé est indispensable, sinon le rappel
  refait à la même heure serait refusé. L'écriture reste conditionnelle et dans
  la même transaction que la remise en file.
- `resend` verrouille la ligne d'origine et refuse si un renvoi existe déjà. La
  mise en file et la ligne d'historique vont dans une même transaction ; l'envoi
  SMTP se fait après, jamais dedans.
- `failedCount` et « Pas partis » ignorent un échec qui a été renvoyé.
- `sentAt` donne l'heure de départ, `createdAt` à défaut.

**Historique**

- Pour une visite, le premier soin est écrit normalement ; les suivants portent
  `after.groupedWith`, l'identifiant de cette première ligne. La requête paginée
  les écarte et le détail les rattache : une visite n'est jamais coupée entre
  deux pages, et le total reste juste. Vaut pour les déplacements et annulations
  des deux côtés, institut et site.
- `EMAIL_RESENT` porte sur le rendez-vous (`APPOINTMENT`) : le nom, le lien et la
  recherche fonctionnent sans rien ajouter.
- `EXPORT` porte le nom français de la liste dans `entityLabel`. La trace est
  écrite avant la réponse : si elle échoue, le fichier n'est pas remis.
- Une activité sans ligne de journal compte comme « Le site ».

**Confidentialité.** La page publique dit aujourd'hui que le journal des e-mails
n'est pas couvert par l'effacement. À corriger dans la même livraison ; le journal
des modifications y reste mentionné.

**Documentation.** Mettre à jour `docs/api.md`, et `docs/vocabulaire.md` pour
« Non envoyé » et « Renvoyé ».

## Vérifications

- PHPUnit : chaque filtre seul et combiné ; bornes de date au changement d'heure ;
  visite groupée à cheval sur deux pages ; rappel périmé puis refait à la même
  heure ; renvoi réussi, échoué, puis double ; effacement avec un message en
  attente ; reprise des anciens e-mails, y compris un rendez-vous passé à un autre
  client.
- Vitest : mise en mots de l'historique et des états d'e-mail.
- À la main, avant fusion : déplacer un rendez-vous des deux côtés, puis le
  retrouver dans l'historique et ses e-mails sur la fiche du client.

## Livraison

Une branche et une PR à part, après la fusion des réservations à plusieurs soins,
dont ce travail dépend (`visitId`). Deux étapes dans cet ordre : e-mails, puis
historique.
