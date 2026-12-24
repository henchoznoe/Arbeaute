# Historique et e-mails — plan de réalisation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal :** retrouver dans l'administration qui (institut ou site) a changé quoi, et quel e-mail est parti à qui.

**Architecture :** on complète `audit_event`, `email_delivery` et les deux écrans existants, sans nouveau journal. Une migration additive relie chaque e-mail à son client et à son renvoi. Les filtres vivent dans l'adresse de la page ; l'API filtre et pagine.

**Tech Stack :** PHP 8.5, Slim 4, MariaDB, PHPUnit ; React Router v8, TypeScript, Vitest. Aucune dépendance nouvelle.

**Spec :** [docs/superpowers/specs/2026-12-24-historique-et-emails-design.md](../specs/2026-12-24-historique-et-emails-design.md). À lire avec ce plan.

## Global Constraints

- Un seul mot de passe admin : l'auteur est « l'institut » ou « le site », jamais un prénom. Aucune connexion ni adresse IP journalisée.
- Le texte des e-mails reste effacé après l'envoi ; seul l'objet est montré.
- « Parti » n'est jamais remplacé par « reçu ».
- Aucun nom, e-mail ni téléphone n'est écrit dans `audit_event` (en ajout seul).
- Migration additive, au prochain numéro libre. Une migration appliquée ne se modifie plus.
- Jamais d'appel SMTP dans une transaction. `now` toujours passé en paramètre dans le domaine.
- Dates des filtres : `YYYY-MM-DD`, heure de Zurich, bornes comprises.
- Écrans et commentaires en français (fr-CH), selon `docs/vocabulaire.md`. PHPStan max, `final`, `strict_types`. knip : aucun export inutilisé. Pas de test de navigateur.
- Branche `feat/historique-et-emails` depuis `main`, **après** la fusion de `feat/reserver-plusieurs-soins`. Une PR relue par Noé ; rien n'est fusionné sans lui.

Commandes utilisées partout :

- `PHPUNIT <filtre>` = `docker compose run --rm api vendor/bin/phpunit --filter <filtre>`
- `pnpm vitest run <fichier>`
- Fin de chaque tâche PHP : `pnpm api:check` ; fin de chaque tâche d'écran : `pnpm check:com`. Les deux finissent sans erreur, puis commit avec le message indiqué.

## Review Focus

1. **Un envoi échoue pendant qu'on efface la personne** : l'erreur SMTP, qui peut citer l'adresse, ne doit pas revenir après l'effacement → tâche 3.
2. **Une ancienne adresse appartient aujourd'hui à quelqu'un d'autre** : effacer la première personne ne touche pas aux e-mails de la seconde → tâche 3.
3. **Recherche contenant `%` ou `_`** : cherchée telle quelle, sans tout afficher → tâches 4 et 6.
4. **Page demandée au-delà de la dernière**, après un filtre plus étroit : dernière page existante, jamais un écran vide → tâches 4 et 6.
5. **Rappel refait à la même heure** : la trace du rappel périmé ne doit pas bloquer le nouveau → tâche 2.

## Fichiers

| Fichier                                         | Rôle                                                       |
| ----------------------------------------------- | ---------------------------------------------------------- |
| `api/migrations/0005_history_emails.sql` (créé) | Colonnes, états, reprise des anciens e-mails               |
| `api/src/Mail/Outbox.php`                       | Client de l'envoi, rappels « Non envoyé »                  |
| `api/src/Admin/AdminEmails.php`                 | Liste filtrée, renvoi relié                                |
| `api/src/Admin/AdminActivity.php`               | Filtres, une ligne par visite                              |
| `api/src/Admin/AdminCustomers.php`              | Condition de recherche partagée                            |
| `src/lib/admin/filters.ts` (créé)               | Adresses des pages filtrées                                |
| `src/components/admin/page-nav.tsx` (créé)      | « Plus récent / Plus ancien », sorti de l'écran Historique |
| `src/components/admin/filter-links.tsx` (créé)  | Rangée de filtres, sortie de l'écran Historique            |
| `src/components/admin/email-row.tsx` (créé)     | Une ligne d'e-mail, partagée par la page et la fiche       |

---

### Task 1 : Migration et reprise des anciens e-mails

**Files :** Create `api/migrations/0005_history_emails.sql`. Test `api/tests/Database/HistoryEmailsMigrationTest.php` (étend `DatabaseTestCase`).

**Interfaces — Produces :** colonnes `email_delivery.customerId`, `email_delivery.resendOfId` ; état `SKIPPED` ; `audit_event.entityType` `EXPORT` ; `audit_event.action` `DOWNLOADED`, `EMAIL_RESENT`.

- [ ] **Step 1 : Test.** Il lit le fichier de migration, en extrait les instructions `UPDATE` et les rejoue sur des lignes posées avec `customerId` à `NULL`.

| Ligne                                                                        | `customerId` attendu |
| ---------------------------------------------------------------------------- | -------------------- |
| Confirmation, rendez-vous de `cus`, même adresse que le rendez-vous          | `cus`                |
| Idem, mais la fiche `cus` a changé d'adresse depuis                          | `cus`                |
| Rendez-vous passé à `autre`, destinataire = ancienne adresse sans fiche      | `NULL`               |
| `LATE_REQUEST_DECLINED` sans rendez-vous, destinataire = adresse de `cus`    | `cus`                |
| `LATE_REQUEST_SUBMITTED` ou `WEEKLY_DIGEST`, destinataire = adresse de `cus` | `NULL`               |

Vérifier aussi que `updatedAt` de chaque ligne n'a pas bougé : `self::assertSame($before, $after)`.

- [ ] **Step 2 :** `PHPUNIT HistoryEmailsMigrationTest` → échec, fichier absent.
- [ ] **Step 3 : Migration.** Vérifier d'abord que `0005` est libre.
  - `customerId` et `resendOfId` : même type que `appointmentId` (`VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NULL`).
  - Clé étrangère `customerId` → `customer (id)` `ON DELETE SET NULL ON UPDATE CASCADE` ; index `(customerId, createdAt)` et `(resendOfId)`.
  - Les trois `ENUM` reprennent toutes leurs valeurs actuelles dans le même ordre, les nouvelles à la fin.
  - Deux `UPDATE`, limités aux types autres que `LATE_REQUEST_SUBMITTED`, `DAILY_DIGEST`, `WEEKLY_DIGEST`, et avec `d.updatedAt = d.updatedAt` : (1) par le rendez-vous quand `a.customerEmail = d.recipient` ; (2) pour les lignes encore `NULL`, par `customer.emailNormalized = d.recipient`.
- [ ] **Step 4 :** `PHPUNIT HistoryEmailsMigrationTest` → passe. `pnpm api:check`.
- [ ] **Step 5 : Commit** `feat(api): relier les e-mails à leur client`

### Task 2 : Destinataire connu et rappels « Non envoyé »

**Files :** Modify `api/src/Mail/Outbox.php`, `api/src/Mail/ScheduledMail.php`, `api/src/Notifications/MailNotifier.php`. Test `api/tests/Mail/OutboxTest.php`, `api/tests/Http/BookingApiTest.php` (demandes de dernière minute).

**Interfaces — Produces :** `Outbox::queue(...)` gagne deux paramètres nommés en fin de liste : `?string $customerId = null, ?string $resendOfId = null`.

- [ ] **Step 1 : Tests.** Ajouter à `OutboxTest` :

```php
public function testKeepsATraceOfAReminderThatNoLongerHolds(): void
// rdv2 annulé après la mise en file, puis drain :
self::assertSame(1, $this->rowCount('email_delivery', "appointmentId = 'rdv2' AND status = 'SKIPPED' AND payload IS NULL AND deduplicationKey IS NULL"));

public function testRebuildsAReminderAtTheSameHourDespiteTheSkippedOne(): void
// visite a+b, b annulé, deux drains :
self::assertCount(1, $this->mailer->sent);
self::assertSame(1, $this->rowCount('email_delivery', "status = 'SKIPPED'"));
self::assertSame(1, $this->rowCount('email_delivery', "status = 'SENT'"));
```

Un rappel d'un rendez-vous de `cus` porte `customerId = 'cus'` ; le bilan de la semaine porte `NULL`. Par l'API, une demande de dernière minute crée `LATE_REQUEST_RECEIVED` avec le client et `LATE_REQUEST_SUBMITTED` avec `NULL`.

- [ ] **Step 2 : Adapter les tests existants** qui comptaient sur la suppression : `testQueuesRemindersOnceAndDropsThoseThatNoLongerHold`, `testRebuildsAReminderWhenAServiceIsCancelledBeforeSending`, `testRemindsOnlyTheNewPersonOfAReassignedVisit`, `testDoesNotRemindAVisitMovedOutOfTheWindow`, `testDropsTheReminderOfAFullyCancelledVisit`. Chacun exclut désormais `SKIPPED` de son compte. `testKeepsAStaleReminderWhenItsReplacementCannotBeQueued` reste inchangé : il prouve que la transaction annule aussi le passage en `SKIPPED`.
- [ ] **Step 3 :** `PHPUNIT OutboxTest` → les nouveaux échouent.
- [ ] **Step 4 : Implémenter.** Dans `drain`, le `DELETE` devient un `UPDATE` vers `SKIPPED`, avec `payload` et `deduplicationKey` à `NULL` et la même condition (`status = 'PENDING' AND attempts = ?`). `$deleted === 1` devient `$skipped === 1`. `MailNotifier::send` et `ScheduledMail::queueReminder` passent `$first->customerId` ; `lateRequestSubmitted` et `lateRequestDeclined` passent `$request->customerId` au seul message du client. L'appel direct à `queue()` de la ligne 85 de `MailNotifier` passe aussi `$first->customerId`.
- [ ] **Step 5 :** `PHPUNIT OutboxTest` → passe. `pnpm api:check`.
- [ ] **Step 6 : Commit** `feat(emails): garder la trace des rappels non envoyés`

### Task 3 : Effacer aussi les e-mails d'une personne

**Files :** Modify `api/src/Admin/AdminData.php` (`anonymize`), `api/src/Mail/Outbox.php` (écriture d'un échec), `src/pages/privacy.tsx`. Test `api/tests/Http/AdminDataApiTest.php`, `api/tests/Mail/OutboxTest.php`.

- [ ] **Step 1 : Tests.**
  - `testErasesTheAddressFromEmailsToo` : après l'effacement de `cus`, ses e-mails ont `recipient = 'Coordonnées effacées'` et `error IS NULL`. Celui en attente est `SKIPPED`, avec `payload` et `deduplicationKey` à `NULL`. L'e-mail non relié (`customerId IS NULL`) envoyé à son adresse, actuelle ou d'un ancien rendez-vous, est effacé aussi.
  - Dans le même test : un e-mail de `autre`, envoyé à une adresse que `cus` a utilisée autrefois, garde son destinataire ; un `WEEKLY_DIGEST` aussi.
  - `testAFailureAfterErasureDoesNotBringTheAddressBack` (`OutboxTest`) : un `Mailer` de test passe la ligne en `SKIPPED` pendant `send`, puis lève `'recipients failed: a@example.ch'`. Attendu : `status = 'SKIPPED'`, `error IS NULL`.
- [ ] **Step 2 :** `PHPUNIT 'Erases|Erasure'` → échec.
- [ ] **Step 3 : Implémenter.** Dans la transaction d'`anonymize`, **avant** de vider les rendez-vous et la fiche : lignes de `customerId = ?`, ou lignes sans client dont le destinataire est l'adresse de la fiche ou d'un de ses rendez-vous, hors types destinés à l'institut. Dans `drain`, l'écriture d'un échec ajoute `AND status = 'PENDING'`.
- [ ] **Step 4 : Page de confidentialité.** Remplacer le paragraphe « Deux traces techniques… » par : « Cet effacement couvre aussi le **journal des e-mails envoyés** : l'adresse destinataire y est remplacée. Le **journal des modifications** garde la date et la nature des changements, sans vos coordonnées. Pour toute question, écrivez à … ». Garder le lien `mailto:` existant.
- [ ] **Step 5 :** `PHPUNIT 'AdminDataApiTest|OutboxTest'` → passe. `pnpm api:check` et `pnpm check:com`.
- [ ] **Step 6 : Commit** `feat(admin): effacer aussi l'adresse des e-mails envoyés`

### Task 4 : API des e-mails, filtres et renvoi relié

**Files :** Modify `api/src/Admin/AdminEmails.php`, `api/src/Http/Controller/AdminDataController.php`, `AdminCustomersController.php`, `AdminController.php`, `docs/api.md`. Test `api/tests/Http/AdminEmailsApiTest.php`, `AdminCustomersApiTest.php`.

**Interfaces — Consumes :** `Outbox::queue(..., customerId:, resendOfId:)`. **Produces :**

```php
public const array FILTERS; // all, failed, waiting, confirmations, changes, reminders, requests, institute
/** @param array{filter: string, q: string, customerId: ?string} $filters */
public static function page(PDO $pdo, array $filters, int $requestedPage): array;
// { deliveries, page, totalPages, totalCount }
/** @return list<array<string, mixed>> */
public static function forCustomer(PDO $pdo, string $customerId, int $limit = 5): array;
```

`GET /api/admin/emails?filter=&q=&customer=&page=` ajoute à la réponse actuelle : `page`, `totalPages`, `totalCount`, `filter`, `q`, `customer: {id, name} | null`. Chaque envoi (ici, sur un rendez-vous et sur une fiche) ajoute à ses champs actuels :

```ts
subject: string
sentAt: string | null
customer: { id: string; name: string } | null // null si inconnu, effacé, ou pour l'institut
forInstitute: boolean
serviceLabel: string | null
resent: boolean // un renvoi existe
```

`GET /api/admin/customers/{id}` ajoute `emails`.

Filtres : `failed` = `FAILED` sans renvoi ; `waiting` = `PENDING` ; `confirmations` = `BOOKING_CONFIRMATION` ; `changes` = `BOOKING_RESCHEDULED`, `BOOKING_CANCELLED` ; `reminders` = `APPOINTMENT_REMINDER` ; `requests` = `LATE_REQUEST_RECEIVED`, `LATE_REQUEST_DECLINED` ; `institute` = `LATE_REQUEST_SUBMITTED`, `DAILY_DIGEST`, `WEEKLY_DIGEST`. Filtre inconnu → `all`.

- [ ] **Step 1 : Tests de la liste.** Chaque filtre seul ; `filter=failed&q=lea` ; recherche par nom sans accent et par adresse ; `q=%25` (soit `%`) ne ramène rien ; 26 envois → 25 puis 1, et `page=99` rend la page 2 ; `customer=cus` ne rend que les siens ; ordre strictement du plus récent au plus ancien ; `customer` à `null` pour une fiche effacée et pour l'institut.
- [ ] **Step 2 : Tests du renvoi.**
  - `echec` renvoyé : `resent` vaut `true` pour `echec`, le nouvel envoi porte `resendOfId = 'echec'`, `failedCount` baisse de 1, et un second renvoi d'`echec` répond 409 « Cet e-mail a déjà été renvoyé. » sans nouvel envoi.
  - Renvoi qui échoue définitivement : seul le nouveau compte dans `failed`, et il peut être renvoyé.
  - Une ligne `PENDING` ou `SKIPPED` répond 409 et ne crée rien.
  - Une ligne d'historique `APPOINTMENT` / `EMAIL_RESENT` existe, avec `after = {startsAt, emailKind}` et aucune adresse dans `changes` ni `entityLabel`.
  - Adapter `testResendsOnlyBookingMessagesRebuiltFromTheAppointment` et `testResendsTheWholeBooking`, qui renvoient deux fois la même ligne : insérer un second échec pour le second renvoi.
- [ ] **Step 3 :** `PHPUNIT AdminEmailsApiTest` → échec.
- [ ] **Step 4 : Implémenter.** Échapper `%`, `_` et `\` comme `AdminCustomers::like`. `resend` : `Transaction::run` qui lit la ligne `FOR UPDATE`, vérifie l'état et l'absence de renvoi, met en file et écrit l'historique ; `Outbox::drain` vient après. Messages : 409 « Ce message n'est plus à renvoyer. » pour `PENDING` et `SKIPPED` ; les autres messages ne changent pas.
- [ ] **Step 5 :** `PHPUNIT 'AdminEmailsApiTest|AdminCustomersApiTest|AdminApiTest'` → passe. Mettre à jour `docs/api.md`. `pnpm api:check`.
- [ ] **Step 6 : Commit** `feat(api): chercher et filtrer les e-mails envoyés`

### Task 5 : Écran des e-mails et fiche client

**Files :** Create `src/lib/admin/filters.ts`, `src/components/admin/page-nav.tsx`, `filter-links.tsx`, `email-row.tsx`. Modify `src/lib/admin/emails.ts`, `src/pages/admin/emails.tsx`, `customer.tsx`, `src/screens/admin/emails.tsx`, `customer.tsx`, `activity.tsx` (utilise les deux composants sortis), `src/components/admin/appointment-email-status.tsx`, `docs/vocabulaire.md`. Test `tests/admin/filters.test.ts`, `tests/admin/emails.test.ts`.

**Interfaces — Produces :**

```ts
export const filterHref: (path: string, current: Record<string, string>, change: Record<string, string>) => string
export const PageNav: (props: { label: string; page: number; totalPages: number; href: (page: number) => string }) => ReactNode
export const FilterLinks: (props: { label: string; options: Record<string, string>; current: string; href: (key: string) => string }) => ReactNode
export const describeEmailState: (delivery: EmailDelivery) => { label: string; variant: 'success' | 'warning' | 'danger' | 'neutral' }
```

« Non envoyé » et « Renvoyé » prennent la variante `neutral` de `StatusBadge`.

- [ ] **Step 1 : Tests.**

```ts
expect(
  filterHref(
    '/admin/emails',
    { filter: 'failed', q: 'léa', page: '3' },
    { filter: 'reminders' },
  ),
).toBe('/admin/emails?filter=reminders&q=l%C3%A9a')
expect(filterHref('/admin/emails', { q: 'léa' }, { page: '2' })).toBe(
  '/admin/emails?q=l%C3%A9a&page=2',
)
expect(filterHref('/admin/emails', { q: 'léa' }, { q: '' })).toBe(
  '/admin/emails',
)
```

`describeEmailState` : `SENT` → « Parti » ; `PENDING` → « En attente » ; `FAILED` → « Pas parti » ; `FAILED` avec `resent` → « Renvoyé » ; `SKIPPED` → « Non envoyé ».

- [ ] **Step 2 :** `pnpm vitest run tests/admin` → échec.
- [ ] **Step 3 : `EmailRow`.** Client (lien vers sa fiche) ou « Institut » ou rien ; adresse ; objet ; soin ; état et heure (`sentAt`, sinon `createdAt`) ; « Voir le rendez-vous ». Sous « Non envoyé » : « Le rendez-vous a changé avant l'envoi. » Erreur, « Message pour Noé » et bouton « Renvoyer » comme aujourd'hui, seulement si l'échec n'est pas déjà renvoyé.
- [ ] **Step 4 : Écran.** Recherche dans un `<Form method="get">` de React Router (étiquette « Chercher un nom ou une adresse », bouton « Chercher »), avec `filter` et `customer` en champs cachés. Filtres : Tous, Pas partis, En attente, Confirmations, Changements, Rappels, Demandes, Pour l'institut. L'avertissement des échecs devient un lien vers `filter=failed`. Avec `customer`, afficher « E-mails de {nom} » et « Voir tous les e-mails ». Le loader transmet l'adresse, comme `src/pages/admin/activity.tsx`. Liste vide avec un filtre : « Aucun e-mail ne correspond ».
- [ ] **Step 5 : « En savoir plus ».** Ajouter : « “Parti” veut dire que le serveur d'envoi a accepté le message. Une adresse qui le refuse plus tard répond dans la boîte d'envoi de l'institut. »
- [ ] **Step 6 : Fiche client.** Section « E-mails » après « Passés ou annulés », absente s'il n'y en a aucun : les 5 derniers et « Voir tous ses e-mails » vers `/admin/emails?customer={id}`.
- [ ] **Step 7 :** `pnpm vitest run tests/admin` → passe. `pnpm check:com`. Regarder la page, la fiche et un rendez-vous dans le navigateur, en largeur mobile et bureau.
- [ ] **Step 8 : Commit** `feat(admin): détailler les e-mails envoyés`

### Task 6 : API de l'historique, filtres et visites groupées

**Files :** Modify `api/src/Admin/AdminActivity.php`, `AdminCustomers.php`, `AdminAppointments.php` (`cancel`, `cancelOne`, déplacement), `api/src/Reservation/Appointments.php` (idem), `api/src/Http/Controller/AdminDataController.php` (`activity`, `export`), `docs/api.md`. Test `api/tests/Http/AdminDataApiTest.php`, `AdminAgendaApiTest.php`, `CustomerApiTest.php`.

**Interfaces — Produces :**

```php
/** @param array{topic: string, actor: string, q: string, from: ?string, to: ?string} $filters */
public static function page(PDO $pdo, array $filters, int $requestedPage): array;
// AdminCustomers, partagé avec searchCustomers ; alias SQL `c`
/** @return array{sql: string, parameters: list<string>} */
public static function searchCondition(string $query): array;
```

`GET /api/admin/activity?topic=&actor=&q=&from=&to=&page=` ; la réponse renvoie les filtres retenus. `actor` : `all`, `institute`, `site`. Nouveaux sujets : `packages` (`PACKAGE`, `CUSTOMER_PACKAGE`) et `exports` (`EXPORT`). Chaque ligne ajoute `group`, vide pour un soin seul, sinon tous les soins par heure :

```ts
group: {
  serviceName: string
  categoryName: string | null
  startsAt: string
  previousStartsAt: string | null
}
;[]
```

- [ ] **Step 1 : Tests des filtres.**
  - Auteur : `institute` et `site` ; une activité sans journal compte comme `site`.
  - Recherche `q=dupont` : ramène rendez-vous, demande, forfait vendu et fiche de la personne, ainsi qu'un rendez-vous sans client lié à ce nom ; rien d'une autre personne. `q=%25` ne ramène rien.
  - Dates : `from=2026-10-25&to=2026-10-25` garde une action à `2026-10-24T22:30Z` et à `2026-10-25T22:30Z`, écarte `2026-10-24T21:30Z` et `2026-10-25T23:30Z`. Date illisible ou bornes inversées : ignorées, et la réponse les rend à `null`.
  - `topic=packages&actor=institute&q=dupont` combinés ; `page=99` rend la dernière page.
- [ ] **Step 2 : Tests des visites**, pour l'institut (`AdminAgendaApiTest`) et le site (`CustomerApiTest`).
  - Déplacer une visite de 2 soins : `totalCount` augmente de 1, `group` a 2 entrées avec ancien et nouvel horaire.
  - Annuler la visite : une ligne. Annuler un seul soin : une ligne, `group` vide.
  - 19 lignes plus récentes que le déplacement : il occupe la 20ᵉ place, entier, et la page 2 ne le répète pas.
- [ ] **Step 3 : Tests des téléchargements.** `exports/appointments?year=2026` écrit `EXPORT` / `DOWNLOADED`, libellé « Rendez-vous 2026 ». Une demande refusée ou sans session n'écrit rien.
- [ ] **Step 4 :** `PHPUNIT 'AdminDataApiTest|AdminAgendaApiTest|CustomerApiTest'` → échec.
- [ ] **Step 5 : Écriture groupée.** `Audit::write` rend déjà l'identifiant : le premier soin est écrit tel quel, les suivants ajoutent `after.groupedWith`. `cancelOne` reçoit `?string $groupedWith` et rend aussi l'identifiant de sa ligne.
- [ ] **Step 6 : Lecture.** `activity_rows` expose en plus `entityId` et `actorType` (`CUSTOMER` pour une activité seule) et écarte les lignes dont `$.after.groupedWith` existe. L'appariement `matched` continue de les voir, sinon leur activité réapparaîtrait seule. `hydrate` lit les lignes groupées par `groupedWith`, en bornant `createdAt` à la page affichée plus une minute pour rester sur l'index. La recherche filtre `entityId` selon `entityType`, par sous-requêtes sur `appointment`, `appointment_request`, `customer_package` et `customer`. Les bornes de date passent par `LocalTime::localDayBounds`.
- [ ] **Step 7 : Téléchargements.** Écrire la trace juste avant de rendre le CSV. Libellés : « Rendez-vous {année} » ou « Rendez-vous », « Clients », « Prestations », « Forfaits », « Séances de forfaits ». `entityId` = le type de l'adresse.
- [ ] **Step 8 :** `PHPUNIT 'AdminDataApiTest|AdminAgendaApiTest|CustomerApiTest|AdminCustomersApiTest'` → passe. Mettre à jour `docs/api.md`. `pnpm api:check`.
- [ ] **Step 9 : Commit** `feat(api): chercher dans l'historique et regrouper les visites`

### Task 7 : Écran de l'historique

**Files :** Modify `src/lib/admin/activity.ts`, `src/pages/admin/activity.tsx`, `src/screens/admin/activity.tsx`, `src/components/admin/activity-list.tsx`, `docs/vocabulaire.md`. Test `tests/admin/activity.test.ts`.

**Interfaces — Consumes :** `filterHref`, `PageNav`, `FilterLinks` (tâche 5) ; `group` et filtres (tâche 6).

- [ ] **Step 1 : Tests.** Ajouter `group: []` au constructeur `row`. `actor` vaut désormais « l'institut » ou « le site » ; adapter les attentes existantes. Nouveaux cas :
  - Visite déplacée de 2 soins : `subject` = `Léa Müller, 2 soins` ; `details` = nouvel horaire, ancien horaire, puis `Visage — Soin, 14:00` et `Visage — Cils, 14:30`.
  - Visite annulée : `Rendez-vous : …`, puis les deux soins.
  - `EMAIL_RESENT` : titre « E-mail renvoyé », détail `Message : Rendez-vous déplacé`, lien vers le rendez-vous.
  - `EXPORT` : titre « Liste téléchargée », sujet « Rendez-vous 2026 », aucun lien.
- [ ] **Step 2 :** `pnpm vitest run tests/admin/activity.test.ts` → échec.
- [ ] **Step 3 : Mise en mots.** `activity-list.tsx` écrit « par l'institut » ou « depuis le site ». Le libellé de `emailKind` vient de `emailKindLabels`.
- [ ] **Step 4 : Écran.** `<Form method="get">` : « Chercher un client », « Du », « Au » (`type="date"`), bouton « Chercher », `topic` et `actor` en champs cachés. Deux `FilterLinks` : Tous / L'institut / Le site, puis Tout, Rendez-vous, Demandes, Clients, Forfaits, Prestations, Horaires et réglages, Téléchargements. Lien « Tout afficher » quand un filtre est actif. Liste vide avec un filtre : « Rien ne correspond ».
- [ ] **Step 5 :** `pnpm vitest run tests/admin` → passe. `pnpm check:com`.
- [ ] **Step 6 : Vérification complète.** Dans le navigateur : déplacer un rendez-vous de deux soins depuis l'admin, puis depuis « Mes rendez-vous » ; retrouver les deux lignes par client et par date, et les e-mails sur la fiche. Mobile et bureau. Puis `docker compose --profile preview up -d --build --wait preview` et `node scripts/smoke.mjs`.
- [ ] **Step 7 : Commit** `feat(admin): chercher dans l'historique`

### Livraison

- [ ] Pousser la branche et ouvrir la PR `feat(admin): détailler l'historique et les e-mails`, avec la liste de ce que Noé doit tester : filtres des deux pages, renvoi d'un échec, effacement d'une personne de test, déplacement des deux côtés. Ne pas fusionner.
