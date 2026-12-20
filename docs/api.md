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

| Méthode et chemin                                                | Rôle                                                                                                                                                                                                                                                                                                                                |
| ---------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `GET /api/health`                                                | Version publiée, lue par le contrôle de déploiement                                                                                                                                                                                                                                                                                 |
| `GET /api/public/catalog`                                        | Catégories et soins visibles, soins réservables (Realdeals compris), forfaits, horaires, entrées du sitemap, bornes et libellés de réservation. Lu par le build pour prérendre, puis par les pages au chargement                                                                                                                    |
| `GET /api/availability?serviceId=&from=YYYY-MM-DD[&realdeals=1]` | `{ days }` : trois semaines autour de `from` (une avant, une après), état et créneaux de chaque jour                                                                                                                                                                                                                                |
| `GET /api/availability/next?serviceId=&from=[&realdeals=1]`      | `{ next: { dateKey, slot } \| null }` : le prochain créneau réservable tout de suite                                                                                                                                                                                                                                                |
| `POST /api/customers/lookup` `{ email }`                         | `{ known }` seulement ; « inconnu » au moindre doute                                                                                                                                                                                                                                                                                |
| `POST /api/bookings`                                             | Réserver. Corps : `serviceId`, `startsAt` (ISO avec fuseau), `hasRealdeals?`, `email`, `firstName?`, `lastName?`, `phone?`, `comment?`, `consent: true`, `website: ""`. Nom et téléphone sont repris de la fiche si l'adresse est connue. `reason` : `INVALID_CUSTOMER`, `SLOT_CONFLICT`, `PACKAGE_AVAILABLE` (avec `redirectPath`) |
| `POST /api/late-requests`                                        | Demande de dernière minute, mêmes champs. `reason` : `INVALID_CUSTOMER`, `SLOT_TAKEN`, `TOO_MANY`                                                                                                                                                                                                                                   |
| `POST /api/package-purchases`                                    | Forfait et première séance : `packageId`, `serviceId`, `startsAt`, `installmentCount` (1, 2 ou 3) et les coordonnées                                                                                                                                                                                                                |
| `POST /api/session` `{ email, website: "" }`                     | Ouvre « Mes rendez-vous » pour quinze minutes ; 401 si l'adresse est inconnue                                                                                                                                                                                                                                                       |
| `DELETE /api/session`                                            | Ferme la session client                                                                                                                                                                                                                                                                                                             |
| `GET /mes-rendez-vous/connexion?email=`                          | Lien des e-mails : ouvre la session puis redirige vers `/mes-rendez-vous` (ou `?error=invalid`)                                                                                                                                                                                                                                     |

Les réservations, demandes et ventes réussies ouvrent aussi la session client,
comme dans la version Next.js.

## Avec la session client

| Méthode et chemin                                    | Rôle                                                                                                                                                                 |
| ---------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `GET /api/me`                                        | Tout l'écran « Mes rendez-vous » : client, forfaits, demandes en attente, rendez-vous à venir (avec `.ics`) et historique (huit derniers), libellés prêts à afficher |
| `GET /api/me/packages`                               | Forfaits encore utilisables en ligne et leurs soins                                                                                                                  |
| `POST /api/me/package-sessions`                      | Réserver une séance de forfait : `customerPackageId`, `serviceId`, `startsAt`, `comment?`, `consent: true`                                                           |
| `GET /api/me/appointments/{id}/availability?from=`   | Calendrier de déplacement (heures réservables seulement)                                                                                                             |
| `GET /api/me/appointments/{id}/next?from=`           | Prochaine heure de déplacement                                                                                                                                       |
| `POST /api/me/appointments/{id}/move` `{ startsAt }` | Déplacer, jusqu'à 24 h avant                                                                                                                                         |
| `POST /api/me/appointments/{id}/cancel`              | Annuler, jusqu'à 24 h avant                                                                                                                                          |
| `POST /api/me/late-requests/{id}/withdraw`           | Retirer une demande en attente                                                                                                                                       |

## Administration

`POST` et `DELETE /api/admin/session` ouvrent et ferment la session de
l'institut. Toutes les autres routes `/api/admin` passent par `AdminOnly` :
sans session, `401` et le message « Votre session a expiré », jamais de
donnée ; leurs réponses sont en `Cache-Control: no-store`. Elles renvoient
les lignes brutes, dates en ISO UTC : la mise en forme (grille, superpositions,
chiffres de la semaine) reste dans les modules purs de `src/lib/admin`.

| Méthode et chemin                                             | Rôle                                                                                                                       |
| ------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------- |
| `POST /api/admin/session` `{ password }`                      | Connexion : `204` et cookie de 30 jours, sinon `401`. Mot de passe comparé tel quel, en temps constant                     |
| `DELETE /api/admin/session`                                   | Déconnexion                                                                                                                |
| `GET /api/admin/session`                                      | La session est valable ; date du jour et ce qui attend Arzu (demandes, superpositions, séances de forfait à trancher)      |
| `GET /api/admin/agenda?date=`                                 | La semaine autour de `date` : rendez-vous (confirmés, terminés, absences), exceptions, horaires, jours affichés            |
| `GET /api/admin/appointments/{id}`                            | Fiche d'un rendez-vous, forfait compris ; `404` s'il n'existe plus                                                         |
| `POST /api/admin/appointments/{id}/status` `{ targetStatus }` | `NO_SHOW` ou `CONFIRMED` (rétablir) ; `409` si l'état a changé ou si l'heure se superpose désormais à un autre rendez-vous |
| `POST /api/admin/appointments/{id}/realdeals` `{ realdeals }` | Noter ou retirer un bon Realdeals (sans effet sur une séance de forfait)                                                   |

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

| Méthode et chemin                                                                                                           | Rôle                                                                                                                                                                                                    |
| --------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `GET /api/admin/search`                                                                                                     | Soins du filtre, première page des rendez-vous et des personnes                                                                                                                                         |
| `GET /api/admin/search/appointments?query=&serviceId=&status=&source=&from=&to=&page=`                                      | Rendez-vous, vingt par page, du plus récent ; une adresse ou un numéro (huit chiffres et plus) se cherchent tels quels, le reste par nom                                                                |
| `GET /api/admin/search/customers?query=&page=`                                                                              | Personnes non anonymisées, dernières vues d'abord                                                                                                                                                       |
| `GET` et `POST /api/admin/customers/{id}`                                                                                   | Fiche (dix prochains et trente derniers rendez-vous, visites, soin habituel, forfaits) ; enregistrement : les rendez-vous à venir suivent les nouvelles coordonnées, une adresse déjà prise est refusée |
| `POST /api/admin/customers/{id}/packages` `{ packageId, installmentCount }`                                                 | Ouvrir un forfait dont tous les soins sont réservables                                                                                                                                                  |
| `GET /api/admin/customer-packages/{id}`                                                                                     | Forfait vendu, séances, échéance et rendez-vous rattachables                                                                                                                                            |
| `POST /api/admin/customer-packages/{id}/installments`, `/extend` `{ expiresOn }`, `/cancel`, `/attach` `{ appointmentIds }` | Paiement, prolongation (vers l'avant seulement), annulation (sans séance à venir ni à trancher), rattachement                                                                                           |
| `POST /api/admin/package-sessions/{id}/decision` `{ decision }`, `/detach`                                                  | Compter ou rendre une séance annulée ou manquée ; détacher un rendez-vous à venir                                                                                                                       |
| `GET /api/admin/package-credits`                                                                                            | Séances qui attendent un choix                                                                                                                                                                          |

## Limites de tentatives

| Action                                    | Clé           | Limite              |
| ----------------------------------------- | ------------- | ------------------- |
| Réservation, forfait                      | IP et adresse | 5 par heure chacune |
| Demande de dernière minute                | IP et adresse | 3 par 24 h chacune  |
| Reconnaissance d'adresse, connexion, lien | IP            | 10 par 15 min       |
| Connexion de l'institut                   | IP            | 5 par 15 min        |
| Déplacement, annulation                   | client        | 10 par heure        |
| Séance de forfait                         | client / IP   | 20 / 10 par heure   |

L'adresse IP est `REMOTE_ADDR` ; `X-Forwarded-For` n'est jamais lu, puisque
n'importe qui peut l'écrire.

## Sessions

Les jetons sont identiques à ceux de la version Next.js (même charge utile,
même encodage, même HMAC-SHA256) : avec les mêmes `ADMIN_SESSION_SECRET` et
`CUSTOMER_SESSION_SECRET`, une session ouverte avant la bascule reste valable
après. `tests/Http/SessionTokenTest.php` le vérifie contre un jeton émis par le
code d'origine.

## Ce qui viendra

- Les e-mails (phase 6) : aujourd'hui `SilentNotifier` ne fait rien partir et
  les champs `confirmationEmailTo` / `notifiedEmail` valent `null`.
- Le reste de l'administration (phases 5e et 5f).
- Les e-mails envoyés depuis l'administration ne portent pas encore le contexte du forfait ; il arrivera avec les gabarits (phase 6).
