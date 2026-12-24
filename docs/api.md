# API publique

Servie par `api/` (Slim 4) sous `/api`, en JSON. Les réponses des actions
gardent la forme des actions serveur de la version Next.js — `ok`, `message`,
et `reason` quand l'écran doit réagir — avec, en plus, un vrai code HTTP.

| Code      | Sens                                                                               |
| --------- | ---------------------------------------------------------------------------------- |
| 200 / 201 | Réussite (`ok: true`) ; 201 quand quelque chose a été créé                         |
| 401       | Session client absente ou expirée (`Messages::CUSTOMER_SESSION_EXPIRED`)           |
| 403       | Écriture qui ne vient pas d'une page du site (en-tête `Origin` absent ou étranger) |
| 409       | Refus métier : créneau pris, rendez-vous plus modifiable, forfait épuisé…          |
| 422       | Saisie invalide ; `reason: "INVALID_CUSTOMER"` quand c'est une coordonnée          |
| 429       | Trop de tentatives                                                                 |

Toute écriture (`POST`, `DELETE`) exige un en-tête `Origin` qui désigne l'hôte
appelé. Le cookie de session est `HttpOnly; SameSite=Lax` (et `Secure` en
production). Aucune réponse n'est mise en cache (`Cache-Control: no-store`).

## Sans session

| Méthode et chemin                                                  | Rôle                                                                                                                                                                                                                                                                                |
| ------------------------------------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `GET /api/health`                                                  | Version publiée, lue par le contrôle de déploiement                                                                                                                                                                                                                                 |
| `GET /api/public/catalog`                                          | Catégories et soins visibles, soins réservables (Realdeals compris), forfaits, horaires, entrées du sitemap, bornes et libellés de réservation. Lu par le build pour prérendre, puis par les pages au chargement                                                                    |
| `GET /api/availability?serviceId=&from=YYYY-MM-DD[&realdeals=1]`   | `{ days }` : trois semaines autour de `from` (une avant, une après), état et créneaux de chaque jour                                                                                                                                                                                |
| `GET /api/availability/next?serviceId=&from=[&realdeals=1]`        | `{ next: { dateKey, slot } \| null }` : le prochain créneau réservable tout de suite                                                                                                                                                                                                |
| `GET /api/availability[/next]?services=&from=[&vouchers=][&busy=]` | Un à trois soins à la suite : `services=id1,id2` dans l'ordre, `vouchers=` ceux pris avec un bon, `busy=<instant>~id1.id2,…` les dates déjà choisies (trois au plus). `/availability` ajoute `visit: { offsets, durationMinutes }`. Requête illisible : `days` vide ou `next: null` |
| `POST /api/customers/lookup` `{ email }`                           | `{ known }` seulement ; « inconnu » au moindre doute                                                                                                                                                                                                                                |
| `POST /api/bookings`                                               | Réserver, voir [ci-dessous](#réserver)                                                                                                                                                                                                                                              |
| `POST /api/late-requests`                                          | Demande de dernière minute, mêmes champs. `reason` : `INVALID_CUSTOMER`, `SLOT_TAKEN`, `TOO_MANY`                                                                                                                                                                                   |
| `POST /api/package-purchases`                                      | Forfait et première séance : `packageId`, `serviceId`, `startsAt`, `installmentCount` (1, 2 ou 3) et les coordonnées                                                                                                                                                                |
| `POST /api/session/code` `{ email, website: "" }`                  | Envoie un code à six chiffres. `reason` : `UNKNOWN_EMAIL` (401), `TOO_MANY` (429), `UNAVAILABLE` (503, envoi désactivé)                                                                                                                                                             |
| `POST /api/session` `{ email, code }`                              | Ouvre « Mes rendez-vous » pour trente jours. 401 avec `reason` : `CODE_WRONG` ou `CODE_EXPIRED` (quinze minutes, cinq essais, un seul usage)                                                                                                                                        |
| `DELETE /api/session`                                              | Ferme la session client                                                                                                                                                                                                                                                             |
| `GET /mes-rendez-vous/connexion?jeton=`                            | Lien personnel des e-mails, signé, valable trente jours : ouvre la session puis redirige vers `/mes-rendez-vous`, ou `?error=lien` (périmé, ou ancien lien `?email=`)                                                                                                               |

Réserver, demander ou acheter un forfait n'ouvre jamais la session et ne modifie
jamais la fiche d'une adresse déjà connue : rien ne prouve qui réserve. Le
rendez-vous garde le nom et le téléphone saisis.

### Réserver

`POST /api/bookings` prend les coordonnées (`email`, `firstName?`, `lastName?`,
`phone?`, `comment?`, `consent: true`, `website: ""`) ; nom et téléphone sont
repris de la fiche si l'adresse est connue. S'y ajoute une à quatre dates, de un
à trois soins sans doublon, enchaînés dans l'ordre donné. Tout est réservé, ou
rien, et la demande compte pour une seule tentative.

```jsonc
{ "visits": [{ "startsAt": "…Z", "services": [{ "serviceId": "svc", "hasRealdeals": false }] }] }
// 201, dates triées par heure
{ "ok": true, "message": "Votre rendez-vous est confirmé.", "booking": {
  "visits": [{ "dateLabel": "…", "startsAt": "…", "endsAt": "…", "priceLabel": "180 CHF",
               "services": [{ "serviceId": "svc", "serviceLabel": "…", "timeLabel": "08:00", "priceLabel": "90 CHF" }] }],
  "calendar": "BEGIN:VCALENDAR…", "confirmationEmailTo": "…" } }
// 409 : `visitIndex` est la place de la date dans la requête ; absent si elle n'est pas connue
{ "ok": false, "reason": "SLOT_CONFLICT", "visitIndex": 1, "message": "…" }
{ "ok": false, "reason": "PACKAGE_AVAILABLE", "visitIndex": 0, "serviceId": "svc", "redirectPath": "…", "message": "…" }
```

`SLOT_CONFLICT` couvre aussi un bon Realdeals inutilisable à cette date.
`redirectPath` mène à la séance de forfait pour ce soin, à l'heure de la date.

L'ancienne forme, `serviceId`, `startsAt` (ISO avec fuseau) et `hasRealdeals?`
à la place de `visits`, reste acceptée : la réussite renvoie `appointment` au
lieu de `booking`, les refus n'ont pas de `visitIndex`, et celui du bon n'a pas
de `reason`. `reason` : `INVALID_CUSTOMER`, `SLOT_CONFLICT`,
`PACKAGE_AVAILABLE`.

## Avec la session client

| Méthode et chemin                                    | Rôle                                                                                                                                                                                                                                                                                                                                                                                                                                                                                     |
| ---------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `GET /api/me`                                        | Tout l'écran « Mes rendez-vous » : client (avec `email`, `phone`, `remindersEnabled`), forfaits, demandes en attente dont l’heure est à venir, rendez-vous à venir (avec `.ics`) et historique (huit derniers), libellés prêts à afficher. Chaque rendez-vous porte `visitId`, `null` pour un soin seul ; `canChange`, `changeDeadlineLabel` et `calendar` valent pour toute sa visite ; `canTighten` est vrai quand « Déplacer » resserrerait les soins, même à la même heure d’arrivée |
| `POST /api/me/profile` `{ phone, remindersEnabled }` | Changer son téléphone et ses rappels ; les rendez-vous à venir suivent. Renouvelle le cookie : un nouveau numéro ferme les autres sessions                                                                                                                                                                                                                                                                                                                                               |
| `POST /api/me/email` `{ email }`                     | Envoyer un code à la nouvelle adresse ; rien ne change encore. `409` si elle sert à quelqu'un d'autre                                                                                                                                                                                                                                                                                                                                                                                    |
| `POST /api/me/email/confirm` `{ email, code }`       | Changer d'adresse. L'ancienne est prévenue ; ce code n'ouvre pas l'espace                                                                                                                                                                                                                                                                                                                                                                                                                |
| `GET /api/me/data`                                   | Ses données en fichier texte, sans les notes d'Arzu ; sans session, renvoi vers « Mes rendez-vous »                                                                                                                                                                                                                                                                                                                                                                                      |
| `GET /api/me/packages`                               | Forfaits encore utilisables en ligne et leurs soins                                                                                                                                                                                                                                                                                                                                                                                                                                      |
| `POST /api/me/package-sessions`                      | Réserver une séance de forfait : `customerPackageId`, `serviceId`, `startsAt`, `comment?`, `consent: true`                                                                                                                                                                                                                                                                                                                                                                               |
| `GET /api/me/appointments/{id}/availability?from=`   | Calendrier de déplacement (heures réservables seulement), d’après les durées enregistrées ; s’arrête à la fin du forfait                                                                                                                                                                                                                                                                                                                                                                 |
| `GET /api/me/appointments/{id}/next?from=`           | Prochaine heure de déplacement                                                                                                                                                                                                                                                                                                                                                                                                                                                           |
| `POST /api/me/appointments/{id}/move` `{ startsAt }` | Déplacer toute la visite, quel que soit le soin désigné ; `startsAt` est l'heure d'arrivée. Jusqu'à 24 h avant le premier soin encore confirmé, sans compter le week-end, ou 30 minutes après la réservation ; `409` si une séance tombait après la fin de son forfait                                                                                                                                                                                                                   |
| `POST /api/me/appointments/{id}/cancel` `{ scope? }` | Annuler ce soin, ou toute sa visite avec `scope: "visit"`. Même délai, compté depuis le premier soin                                                                                                                                                                                                                                                                                                                                                                                     |
| `POST /api/me/late-requests/{id}/withdraw`           | Retirer une demande en attente                                                                                                                                                                                                                                                                                                                                                                                                                                                           |

## Administration

`POST` et `DELETE /api/admin/session` ouvrent et ferment la session de
l'institut. Toutes les autres routes `/api/admin` passent par `AdminOnly` :
sans session, `401` et le message « Votre session a expiré », jamais de
donnée ; leurs réponses sont en `Cache-Control: no-store`. Elles renvoient
les lignes brutes, dates en ISO UTC : la mise en forme (grille, superpositions,
chiffres de la semaine) reste dans les modules purs de `src/lib/admin`.

| Méthode et chemin                                                                 | Rôle                                                                                                                                                                                                                                                                                                                                                                                                |
| --------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `POST /api/admin/session` `{ password }`                                          | Connexion : `204` et cookie de 30 jours, sinon `401`. Mot de passe comparé tel quel, en temps constant                                                                                                                                                                                                                                                                                              |
| `DELETE /api/admin/session`                                                       | Déconnexion                                                                                                                                                                                                                                                                                                                                                                                         |
| `GET /api/admin/session`                                                          | La session est valable ; date du jour et ce qui attend Arzu (demandes, superpositions, séances de forfait à trancher)                                                                                                                                                                                                                                                                               |
| `GET /api/admin/agenda?date=`                                                     | La semaine autour de `date` : rendez-vous (confirmés, terminés, absences), exceptions, horaires, jours affichés. Chaque rendez-vous porte `visitId` (`null` pour un soin seul) et `markers` : `allergies`, `comment`, `consentForm`, `firstVisit` (premier connu du site), `absences` (nombre), `notes`                                                                                             |
| `GET /api/admin/free-hours?serviceId=&date=`                                      | Heures libres d'un soin sur sept jours à partir de `date`, sans le délai de réservation en ligne : `days: { "2026-12-23": { state, slots } }`                                                                                                                                                                                                                                                       |
| `GET /api/admin/appointments/{id}`                                                | Fiche d'un rendez-vous, forfait compris ; `404` s'il n'existe plus. `customerNotes` porte allergies, préférences et note de la fiche, `markers` les mêmes repères que l'agenda. `visit: [{ id, serviceLabel, startsAt, status }]` liste les autres soins de la visite, annulés compris ; `emailDeliveries` comprend les envois de la visite et la confirmation commune aux dates réservées ensemble |
| `POST /api/admin/appointments` et `/{id}`                                         | Créer ou modifier ; l’heure tombe sur un quart d’heure, sauf si la modification la laisse telle quelle. Dans une visite, les coordonnées et le client valent pour tous les soins confirmés (les autres la quittent si le client change) ; changer l’heure fait sortir ce soin, changer de soin l’y laisse. Sans changement de soin, le prix et les durées promis restent                            |
| `POST /api/admin/appointments/{id}/status` `{ targetStatus, scope? }`             | `NO_SHOW` ou `CONFIRMED` (rétablir) ; `409` si l'état a changé ou si l'heure se superpose désormais à un autre rendez-vous, ou si le forfait ne peut plus reprendre la séance. `scope: "visit"` note l'absence pour tous les soins confirmés de la visite ; rétablir n'agit que sur ce soin                                                                                                         |
| `POST /api/admin/appointments/{id}/cancel` `{ scope? }`                           | Annuler ce soin, ou tous les soins confirmés de sa visite avec `scope: "visit"` ; `409` s'il n'est plus confirmé                                                                                                                                                                                                                                                                                    |
| `GET /api/admin/appointments/{id}/reschedule?date=&scope=`                        | Écran « Déplacer » : sept jours d'heures libres, sans délai ni période réservable, et superpositions actuelles. Avec `scope=visit`, pour toute la visite. `visitStartsAt` est l'heure d'arrivée actuelle, proposée seulement si les soins ne se suivent pas exactement ; `confirmed: false` si le rendez-vous ne se déplace plus                                                                    |
| `POST /api/admin/appointments/{id}/move` `{ expectedStartsAt, startsAt, scope? }` | Déplacer ce soin, qui quitte alors sa visite, ou toute la visite avec `scope: "visit"` : `startsAt` est alors l'heure d'arrivée. `expectedStartsAt` est toujours l'heure affichée du soin désigné ; `409` si elle a changé ou si l'heure voulue n'est plus libre, ou si une séance tombait après la fin du forfait                                                                                  |
| `POST /api/admin/appointments/{id}/realdeals` `{ realdeals }`                     | Noter ou retirer un bon Realdeals (sans effet sur une séance de forfait)                                                                                                                                                                                                                                                                                                                            |

### Horaires et réglages

| Méthode et chemin                                                         | Rôle                                                                                                                                                                                                                                                                  |
| ------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `GET /api/admin/availability?month=`                                      | Semaine habituelle et jours particuliers autour du mois (marge de 180 jours pour les longues périodes)                                                                                                                                                                |
| `POST /api/admin/weekly-availability` `{ dayOfWeek, startTime, endTime }` | Ajouter une plage habituelle ; `error: invalid-range` ou `overlap-range`                                                                                                                                                                                              |
| `DELETE /api/admin/weekly-availability/{id}`                              | Retirer une plage habituelle                                                                                                                                                                                                                                          |
| `POST /api/admin/availability-exceptions`                                 | Créer une période d'un coup : `type`, `date`, `endDate?`, `startTime?`, `endTime?`, `label?`, `shortcut` (`CUSTOM`, `ALL_DAY`, `VACATION`, `COPY_WEEKLY`), `copyDayOfWeek?` ; `error: invalid-exception`, `overlap-exception` ou `range-too-long` (180 jours au plus) |
| `DELETE /api/admin/availability-exception-groups/{groupId}`               | Retirer toute une période saisie en une fois                                                                                                                                                                                                                          |
| `GET` et `POST /api/admin/settings/agenda` `{ visibleDays }`              | Jours affichés par la grille, au moins un                                                                                                                                                                                                                             |
| `GET` et `POST /api/admin/settings/booking`                               | Les cinq règles de réservation ; le délai doit rester plus court que la période réservable (mois de 28 jours)                                                                                                                                                         |

Les heures d'ouverture figurent aussi dans les pages prérendues (pied de page,
JSON-LD) : elles y suivront par la publication automatique (phase 5e). Les
créneaux proposés, eux, sont toujours calculés en direct.

### Recherche, fiches et forfaits vendus

| Méthode et chemin                                                                                                           | Rôle                                                                                                                                                                                                                                                                                                               |
| --------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `GET /api/admin/search/customers?query=&page=`                                                                              | Personnes non anonymisées, dernières vues d'abord                                                                                                                                                                                                                                                                  |
| `GET` et `POST /api/admin/customers/{id}`                                                                                   | Fiche (trente prochains et trente derniers rendez-vous, visites, soin habituel, forfaits, cinq derniers `emails`) ; enregistrement : les rendez-vous à venir suivent les nouvelles coordonnées, une adresse déjà prise est refusée. Une visite compte une fois dans les comptes, quel que soit son nombre de soins |
| `POST /api/admin/customers/{id}/packages` `{ packageId, installmentCount }`                                                 | Ouvrir un forfait dont tous les soins sont réservables                                                                                                                                                                                                                                                             |
| `GET /api/admin/customer-packages/{id}`                                                                                     | Forfait vendu, séances, échéance et rendez-vous rattachables                                                                                                                                                                                                                                                       |
| `POST /api/admin/customer-packages/{id}/installments`, `/extend` `{ expiresOn }`, `/cancel`, `/attach` `{ appointmentIds }` | Paiement, prolongation (vers l'avant seulement), annulation (sans séance à venir ni à trancher), rattachement                                                                                                                                                                                                      |
| `POST /api/admin/package-sessions/{id}/decision` `{ decision }`, `/detach`                                                  | Compter ou rendre une séance annulée ou manquée ; détacher un rendez-vous à venir                                                                                                                                                                                                                                  |
| `GET /api/admin/package-credits`                                                                                            | Séances qui attendent un choix                                                                                                                                                                                                                                                                                     |

### Catalogue, fichiers et publication

Chaque écriture de cette section pose une demande de mise en ligne (voir
[publication automatique](migration-hostinger.md#publication-automatique)) ; les
lectures renvoient `publication: { state: 'up-to-date' | 'pending' | 'stalled' }`.

| Méthode et chemin                                                                        | Rôle                                                             |
| ---------------------------------------------------------------------------------------- | ---------------------------------------------------------------- |
| `GET /api/admin/catalog`                                                                 | Groupes et toutes leurs prestations, mises de côté comprises     |
| `POST /api/admin/service-categories[/{id}]` `{ name, description, color }`               | Créer ou modifier un groupe                                      |
| `POST /api/admin/service-categories/{id}/toggle`, `/move` `{ direction }`                | Désactiver ou réactiver ; monter ou descendre                    |
| `GET /api/admin/service-form`, `GET /api/admin/services/{id}`                            | Formulaire vide, ou fiche d'une prestation avec ses fichiers     |
| `POST /api/admin/services[/{id}]`                                                        | Créer ou modifier (prix en centimes `priceCents`) ; renvoie `id` |
| `POST /api/admin/services/{id}/duplicate`, `/archive`, `/move`                           | Dupliquer (même photo), mettre de côté, changer l'ordre          |
| `DELETE /api/admin/services/{id}`                                                        | Supprimer une prestation jamais réservée (409 sinon)             |
| `POST` et `DELETE /api/admin/services/{id}/image`, `/consent-form`                       | Envoi multipart (champ `file`) ou retrait de la photo ou du PDF  |
| `GET /api/admin/packages`, `GET /api/admin/package-form`, `GET /api/admin/packages/{id}` | Forfaits proposés ; formulaire vide ; fiche d'un forfait         |
| `POST /api/admin/packages[/{id}]`                                                        | Créer ou modifier ; chaque soin doit être réservable en ligne    |
| `POST /api/admin/packages/{id}/archive` `{ archived }`, `/move`                          | Mettre de côté ou remettre ; changer l'ordre                     |
| `POST` et `DELETE /api/admin/packages/{id}/image`                                        | Affiche du forfait                                               |

Une photo (JPEG, PNG ou WebP, 5 Mo, 40 mégapixels au plus) est réorientée,
convertie en WebP et enregistrée en quatre largeurs dans
`media/uploads/<dossier>/<nom>-<hasard>[-384|-828|-1080].webp` ; la balise
`<img>` en tire son `srcset`. Un PDF (10 Mo) est reconnu à sa signature. Un
fichier remplacé n'est effacé que si plus aucune fiche ne le nomme.

### Historique et données

| Méthode et chemin                                              | Rôle                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                        |
| -------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `GET /api/admin/activity?topic=&actor=&q=&from=&to=&page=`     | Fil « Historique », vingt lignes par page : journal et activité des rendez-vous appariés (lien `activityId`, ou heures et rendez-vous pour les lignes importées), avec les noms utiles ; la mise en mots est faite par l'écran. `actor` : `all`, `institute`, `site` ; `q` cherche une personne ; `from` et `to`, jours de Bulle compris, sont ignorés s'ils sont illisibles ou inversés. Une visite déplacée ou annulée d'un geste forme une ligne, ses soins dans `group` (`groupedWith` dans le journal) |
| `GET /api/admin/exports/{type}`                                | CSV (`appointments` avec `from`, `to`, `status` ou `year`, `customers`, `catalog`, `packages`, `package-sessions`) ; hors du groupe protégé : une session absente redirige vers la connexion, un refus vers `/admin/data?export=…`. Chaque téléchargement laisse une ligne dans l'historique                                                                                                                                                                                                                |
| `POST /api/admin/anonymization/preview` `{ email }`            | Personne trouvée, nombre de rendez-vous et phrase de confirmation                                                                                                                                                                                                                                                                                                                                                                                                                                           |
| `GET /api/admin/emails?filter=&q=&customer=&page=`             | Envois du plus récent au plus ancien, vingt-cinq par page. `filter` : `all`, `failed`, `waiting`, `confirmations`, `changes`, `reminders`, `requests`, `institute` ; `q` cherche un nom ou une adresse. Chaque envoi porte l'adresse d'alors, l'objet, le client, le soin, `sentAt` et `resent` (un renvoi existe). Aussi : échecs non renvoyés, envois du jour, messages en attente et plafonds                                                                                                            |
| `POST /api/admin/emails/{id}/resend`                           | Reconstruit une confirmation, un déplacement ou une annulation depuis le rendez-vous et l'envoie aussitôt ; une seule fois par échec (`409` ensuite), et l'historique en garde la trace                                                                                                                                                                                                                                                                                                                     |
| `POST /api/admin/anonymization` `{ customerId, confirmation }` | Efface les coordonnées (fiche, rendez-vous, activité) ; le trigger d'identité expire sa session                                                                                                                                                                                                                                                                                                                                                                                                             |

## Limites de tentatives

| Action                                   | Clé           | Limite                  |
| ---------------------------------------- | ------------- | ----------------------- |
| Réservation, forfait                     | IP et adresse | 5 par heure chacune     |
| Demande de dernière minute               | IP et adresse | 3 par 24 h chacune      |
| Reconnaissance d'adresse, saisie du code | IP            | 10 par 15 min           |
| Envoi d’un code                          | IP / client   | 10 par 15 min / 5 par h |
| Envoi d’un code, tout le site            | —             | 50 par 24 h             |
| Connexion de l'institut                  | IP            | 5 par 15 min            |
| Déplacement, annulation                  | client        | 10 par heure            |
| Séance de forfait                        | client / IP   | 20 / 10 par heure       |

L'adresse IP est `REMOTE_ADDR` (Hostinger y remet celle du visiteur, même
derrière son CDN) ; `X-Forwarded-For` n'est jamais lu, puisque
n'importe qui peut l'écrire.

## Sessions

Les jetons sont identiques à ceux de la version Next.js (même charge utile,
même encodage, même HMAC-SHA256) : avec les mêmes `ADMIN_SESSION_SECRET` et
`CUSTOMER_SESSION_SECRET`, une session ouverte avant la bascule reste valable
après. `tests/Http/SessionTokenTest.php` le vérifie contre un jeton émis par le
code d'origine.

## Ce qui viendra

- Rien de plus côté API : la suite est la recette sur Hostinger (phase 8).
