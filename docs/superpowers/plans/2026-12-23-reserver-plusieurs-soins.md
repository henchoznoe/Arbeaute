# Réserver plusieurs soins et plusieurs dates — plan de réalisation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal :** réserver en une confirmation jusqu'à quatre dates de un à trois soins à la suite, puis gérer chaque date comme une seule visite.

**Architecture :** un soin reste une ligne `appointment`. `visitId` relie les soins d'une date, `bookingId` les dates confirmées ensemble. Une classe `Visit` porte les durées, l'ordre d'écriture et les membres ; le calcul de créneaux existant reçoit la durée totale. L'API et les e-mails d'abord, les écrans ensuite.

**Tech Stack :** PHP 8.5, Slim 4, MariaDB, PHPUnit ; React Router v8, TypeScript, Vitest. Aucune dépendance nouvelle.

**Spec :** [docs/superpowers/specs/2026-12-23-reserver-plusieurs-soins-design.md](../specs/2026-12-23-reserver-plusieurs-soins-design.md). À lire avec ce plan.

## Global Constraints

- Trois soins au plus par visite, sans doublon ; quatre dates au plus par réservation.
- Réserver un seul soin à une seule date ne gagne aucune étape ; ses e-mails ne changent pas.
- Tout ou rien : une transaction (`Transaction::run`) puis `BookingLock::acquire` avant tout calcul de créneau.
- `visitId` est `NULL` pour un soin seul ; `bookingId` est `NULL` pour une seule date.
- Aucun trigger ne change. Migration additive, une seule version.
- L'ancienne forme de chaque requête reste acceptée (onglets ouverts pendant le déploiement).
- Le délai de 24 h se compte depuis le premier soin encore confirmé de la visite.
- Créneaux jamais mis en cache ; `now` toujours passé en paramètre dans le domaine.
- Écrans, e-mails et commentaires en français (fr-CH), selon `docs/vocabulaire.md`. L'écran dit « rendez-vous », jamais « visite » côté public.
- PHPStan max sans exception, `final`, `strict_types`. knip : aucun export inutilisé. Pas de test de navigateur.
- Branche `feat/reserver-plusieurs-soins` depuis `main`, une PR relue par Noé. Rien n'est fusionné sans lui.

Commandes utilisées partout :

- `PHPUNIT <filtre>` = `docker compose run --rm api vendor/bin/phpunit --filter <filtre>`
- `pnpm vitest run <fichier>`
- Fin de chaque tâche PHP : `pnpm api:check` ; fin de chaque tâche d'écran : `pnpm check:com`. Les deux doivent finir sans erreur, puis commit avec le message indiqué.

## Review Focus

1. **Second soin hors du quart d'heure** (un soin de 20 min donne 14:20) : Arzu doit pouvoir corriger un numéro sans que l'heure soit refusée → tâche 9.
2. **Rappel du matin, visite qui commence dans moins de deux heures** : ne pas envoyer un rappel pour le seul second soin → tâche 6.
3. **Visite déjà commencée** : le second soin, encore à venir, ne doit être ni déplaçable ni annulable en ligne → tâche 7.
4. **Double clic ou deux personnes sur la même suite d'heures** : une seule réservation, aucune ligne orpheline → tâche 4.
5. **Retour en arrière dans le parcours** (retirer un soin, une date, changer d'avis) : jamais d'heure gardée pour une durée qui n'est plus la bonne → tâches 10 à 12.

## Fichiers

| Fichier                                                                      | Rôle                                                                    |
| ---------------------------------------------------------------------------- | ----------------------------------------------------------------------- |
| `api/migrations/0004_visits.sql` (créé)                                      | Les deux colonnes et leurs index                                        |
| `api/src/Reservation/Visit.php` (créé)                                       | Durées, heures, ordre d'écriture, membres, prix, demande de créneaux    |
| `api/src/Reservation/VisitMover.php` (créé)                                  | Déplacement d'une visite, partagé par le client et l'admin              |
| `api/src/Http/Controller/VisitInput.php` (créé)                              | Lecture et limites des visites reçues                                   |
| `src/lib/reservation/visits.ts` (créé)                                       | État pur du parcours : soins, dates, regroupements                      |
| `src/components/reservation/use-visit-calendar.ts` (créé)                    | Calendrier du parcours, sorti de `reservation-wizard.tsx` (1001 lignes) |
| `src/components/reservation/visit-services.tsx`, `chosen-visits.tsx` (créés) | Soins de la date en cours ; dates déjà choisies                         |
| Fichiers existants                                                           | Listés par tâche                                                        |

---

### Task 1 : Colonnes et durées d'une visite

**Files :** Create `api/migrations/0004_visits.sql`, `api/src/Reservation/Visit.php`. Modify `api/src/Reservation/Appointment.php`, `AppointmentWriter.php`. Test `api/tests/Reservation/VisitTest.php` (étend `DatabaseTestCase`).

**Interfaces — Produces :**

```php
// Appointment : deux propriétés ajoutées en fin de constructeur
public ?string $visitId = null, public ?string $bookingId = null
// AppointmentWriter::insertConfirmed : clés facultatives 'visitId'?: ?string, 'bookingId'?: ?string
final class Visit {
    public const int MAX_SERVICES = 3;
    public const int MAX_VISITS = 4;
    /** @param non-empty-list<ServiceTimings> $services */
    public static function timings(array $services): ServiceTimings;
    /** Décalage du début de chaque soin, en minutes. @return list<int> */
    public static function offsets(array $services): array;
    /** Ordre d'écriture sûr pour le trigger. @param list<array{from: DateTimeImmutable, to: DateTimeImmutable}> $moves @return list<int> */
    public static function writeOrder(array $moves): array;
    /** Soins confirmés de la même visite, par heure ; lui-même s'il est seul. @return list<Appointment> */
    public static function members(PDO $pdo, Appointment $appointment, bool $forUpdate = false): array;
    /** @param non-empty-list<Appointment> $members */
    public static function priceLabel(array $members): string;
}
```

- [ ] **Step 1 : tests qui échouent**

```php
public function testAddsServicesWithTheirBuffersBetweenThem(): void
{
    $services = [new ServiceTimings(30, 0, 5), new ServiceTimings(60, 10, 15)];
    self::assertEquals(new ServiceTimings(105, 0, 15), Visit::timings($services));
    self::assertSame([0, 45], Visit::offsets($services));
}

public function testWritesLaterMovesLastFirstThenEarlierOnesInOrder(): void
{
    $at = static fn (string $time): DateTimeImmutable => new DateTimeImmutable("2026-08-10T{$time}:00Z");
    self::assertSame([1, 0], Visit::writeOrder([['from' => $at('06:00'), 'to' => $at('06:15')], ['from' => $at('06:30'), 'to' => $at('06:45')]]));
    self::assertSame([0, 1], Visit::writeOrder([['from' => $at('06:15'), 'to' => $at('06:00')], ['from' => $at('06:45'), 'to' => $at('06:30')]]));
    // Resserrement : le premier recule, le dernier avance.
    self::assertSame([0, 1], Visit::writeOrder([['from' => $at('06:00'), 'to' => $at('06:15')], ['from' => $at('07:30'), 'to' => $at('06:45')]]));
}

public function testMembersAreTheConfirmedServicesOfTheVisit(): void
{
    $this->bookableInstitute();
    $this->appointment('b', '2026-08-10 06:30:00.000', '2026-08-10 07:00:00.000', ['visitId' => 'v']);
    $this->appointment('a', '2026-08-10 06:00:00.000', '2026-08-10 06:30:00.000', ['visitId' => 'v']);
    $this->appointment('x', '2026-08-10 07:00:00.000', '2026-08-10 07:30:00.000', ['visitId' => 'v', 'status' => 'CANCELLED']);
    $this->appointment('seul', '2026-08-10 08:00:00.000', '2026-08-10 08:30:00.000');
    $ids = fn (string $id): array => array_column(Visit::members($this->pdo, Appointment::find($this->pdo, $id) ?? throw new \LogicException()), 'id');
    self::assertSame(['a', 'b'], $ids('b'));
    self::assertSame(['seul'], $ids('seul'));
}
```

Ajouter `testPriceLabel` : deux soins à 9000 → `180 CHF` (espace insécable, comme `French::price`) ; un des deux avec bon → `90 CHF, et bon Realdeals à présenter sur place` ; tous avec bon → `Realdeals::INSTRUCTION`.

- [ ] **Step 2 :** `PHPUNIT VisitTest` → échoue (`Visit` inconnue).
- [ ] **Step 3 : migration.** Même type que `appointment.id` :

```sql
-- `visitId` relie les soins d'une même venue ; `bookingId`, les dates
-- confirmées ensemble. NULL : rien à relier.
ALTER TABLE appointment
  ADD COLUMN visitId   VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NULL,
  ADD COLUMN bookingId VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NULL,
  ADD KEY appointment_visitId_idx (visitId),
  ADD KEY appointment_bookingId_idx (bookingId);
```

- [ ] **Step 4 : implémenter les signatures ci-dessus.** `timings` : installation du premier, rangement du dernier, tout le reste dans la durée. `withPreviousStartsAt` devient `clone($this, ['previousStartsAt' => $previous])`, pour ne perdre aucune propriété. `writeOrder` : indices où `to > from` du dernier au premier, puis les autres du premier au dernier.
- [ ] **Step 5 :** `PHPUNIT VisitTest`, puis `pnpm api:check` → verts.
- [ ] **Step 6 : commit** `feat(api): relier les soins d'une même visite`

### Task 2 : Heures libres pour plusieurs soins

**Files :** Create `api/src/Http/Controller/VisitInput.php`. Modify `api/src/Reservation/Availability/WindowRequest.php`, `PdoWindowLoader.php`, `Availability.php`, `api/src/Reservation/Visit.php`, `api/src/Http/Controller/PublicController.php`, et tous les appels qui passent `excludeAppointmentId` (`Appointments`, `CustomerController`, `AvailabilityTest`, `PdoWindowLoaderTest`). Test `api/tests/Http/PublicApiTest.php`.

**Interfaces**

- Consumes : `Visit::timings`, `Visit::offsets`.
- Produces :

```php
// WindowRequest : `?string $excludeAppointmentId` est remplacé, à la même place, par
/** @var list<string> */ public array $excludeAppointmentIds = [],
// et reçoit en dernier
/** @var list<BookedAppointment> heures déjà choisies dans la même réservation */ public array $busy = [],
// Visit
/** null si un soin n'est pas réservable, REALDEALS inclus. @param non-empty-list<array{serviceId: string, hasRealdeals: bool}> $choices @return non-empty-list<BookableService>|null */
public static function services(PDO $pdo, array $choices): ?array;
/** Échéance la plus proche parmi les soins pris avec un bon. @param list<BookableService> $services */
public static function validUntil(array $services, array $choices): ?string;
// VisitInput : lève InvalidInput('visits')
/** @param array<mixed> $services @return non-empty-list<array{serviceId: string, hasRealdeals: bool}> 1 à 3, sans doublon */
public static function choices(array $services): array;
```

Requête ajoutée à `GET /api/availability` et `/api/availability/next`, à côté de l'ancienne forme :

- `services=id1,id2` : soins dans l'ordre ; `vouchers=id2` : ceux pris avec un bon ;
- `busy=2026-08-10T06:00:00.000Z~id1.id2,…` : dates déjà choisies, trois au plus. Le serveur en calcule l'occupation, installation et rangement compris.

Réponse de `/availability` : `days`, plus `visit: { offsets: [0, 45], durationMinutes: 105 }` pour la nouvelle forme. L'écran affiche ainsi des heures exactes sans connaître les temps d'installation.

- [ ] **Step 1 : tests qui échouent** dans `PublicApiTest`. Dans `setUp`, ajouter `sourcils` (catégorie `cat`, 60 min, installation 10).

```php
public function testOffersOnlyStartsWhereEveryServiceFitsInARow(): void
{
    $body = self::json($this->call('GET', '/api/availability?services=svc,sourcils&from=2026-08-10'));
    $labels = array_column(self::arrayAt($body, 'days.2026-08-10.slots'), 'label');
    self::assertContains('09:45', $labels); // 100 min : finit à 11:25
    self::assertNotContains('10:00', $labels); // enjamberait la pause de 11:30
    self::assertSame([0, 40], self::at($body, 'visit.offsets'));
    self::assertSame(100, self::at($body, 'visit.durationMinutes'));
}

public function testHidesHoursTakenByAnotherChosenDate(): void
{
    $body = self::json($this->call('GET', '/api/availability?services=svc&from=2026-08-10&busy=2026-08-10T07:00:00.000Z~svc'));
    $labels = array_column(self::arrayAt($body, 'days.2026-08-10.slots'), 'label');
    self::assertContains('08:30', $labels);
    self::assertNotContains('08:45', $labels);
    self::assertNotContains('09:15', $labels);
    self::assertContains('09:30', $labels);
}
```

Ajouter `testNeverOffersOnRequestHoursForSeveralServicesOrDates` (réglage `lateRequestsEnabled` actif : aucun `state` `ON_REQUEST` avec deux soins, ni avec un soin et `busy`), et `testRefusesUnbookableOrMalformedChoices` (soin archivé, doublon, quatre soins, `busy` illisible → `days` vide, code 200, comme une requête mal formée aujourd'hui).

- [ ] **Step 2 :** `PHPUNIT PublicApiTest` → les nouveaux échouent.
- [ ] **Step 3 : implémenter.** `PdoWindowLoader` : `id NOT IN (…)` seulement si la liste n'est pas vide ; `busy` s'ajoute aux rendez-vous chargés. `nextAvailable` recopie `busy` et la liste d'exclusion. Deux soins ou un `busy` → `BookingSettings::withoutLateRequests()`.
- [ ] **Step 4 :** `pnpm api:check` → vert, anciens tests compris.
- [ ] **Step 5 : commit** `feat(api): proposer les heures où plusieurs soins tiennent à la suite`

### Task 3 : E-mails d'une réservation et d'une visite

**Files :** Modify `api/src/Mail/Templates.php`, `api/src/Reservation/Calendar.php`, `api/src/Notifications/{Notifier,MailNotifier,SilentNotifier}.php`, `api/tests/Support/RecordingNotifier.php`, `api/src/Admin/AdminEmails.php`. Test `TemplatesTest`, `OutboxTest`, `AdminEmailsApiTest`.

**Interfaces**

- Consumes : `Visit::members`, `Visit::priceLabel`.
- Produces :

```php
// Notifier. Une visite d'un seul soin délègue à la méthode existante : même message qu'aujourd'hui.
/** @param non-empty-list<non-empty-list<Appointment>> $visits par date */
public function bookingConfirmed(array $visits): ?string;
/** @param non-empty-list<Appointment> $members previousStartsAt renseigné */
public function visitRescheduled(array $members): ?string;
/** @param non-empty-list<Appointment> $cancelled @param list<Appointment> $kept */
public function visitCancelled(array $cancelled, array $kept): ?string;
// Calendar. UID = visitId, sinon id du rendez-vous : un déplacement met à jour le même événement.
/** @param non-empty-list<non-empty-list<Appointment>> $visits */
public static function visits(array $visits, DateTimeImmutable $now): string;
```

`RecordingNotifier` consigne `booking:<dates>`, `visit-rescheduled:<soins>`, `visit-cancelled:<annulés>/<gardés>`.

- [ ] **Step 1 : tests qui échouent.** `TemplatesTest`, pour deux dates (10 août 08:00 Soin éclat + 08:30 Sourcils ; 24 août 08:00 Soin éclat) :
  - objet `2 rendez-vous confirmés, dès le lundi 10 août` ; une seule date à deux soins garde `Rendez-vous confirmé : …` ;
  - texte et HTML contiennent chaque date, `08:00 Visage — Soin éclat`, `08:30 Visage — Sourcils` et un prix par date ; aucun total général ;
  - bouton d'agenda absent avec deux dates, présent avec une ;
  - annulation d'un seul soin : contient `Votre Visage — Sourcils à 08:30 est maintenu` ; annulation complète : ne contient pas `maintenu`.

  `OutboxTest::testAttachesOneCalendarEventPerVisit` : une seule pièce jointe, deux `BEGIN:VEVENT`, une seule paire `VCALENDAR`.

  `AdminEmailsApiTest::testResendsTheWholeBooking` : confirmation `FAILED` rattachée au premier soin d'une réservation de deux dates → le message renvoyé contient les deux ; une date annulée entre-temps n'y est plus. Annulation d'une visite renvoyée : seuls les soins de même `visitId` et même `cancelledAt`.

- [ ] **Step 2 :** `PHPUNIT 'TemplatesTest|OutboxTest|AdminEmailsApiTest'` → les nouveaux échouent.
- [ ] **Step 3 : implémenter.** S'appuyer sur `Templates::compose` et les messages existants. Un envoi est rattaché au premier soin de la première date. Dans `AdminEmails::resend`, regrouper par `bookingId`, puis `visitId` ; s'il ne reste aucun soin confirmé, reconstruire le rendez-vous seul comme aujourd'hui.
- [ ] **Step 4 :** `pnpm api:check` → vert ; les tests d'un seul rendez-vous n'ont pas été modifiés.
- [ ] **Step 5 : commit** `feat(emails): confirmer une réservation entière en un message`

### Task 4 : Tout réserver, ou rien

**Files :** Modify `api/src/Reservation/Appointments.php`, `ReservationException.php`. Test `api/tests/Reservation/AppointmentsTest.php`, `api/tests/Database/ConcurrencyTest.php`.

**Interfaces**

- Consumes : `Visit::services|timings|offsets|validUntil`, `insertConfirmed` (tâche 1), `WindowRequest` (tâche 2).
- Produces :

```php
// ReservationException : second paramètre
public readonly ?int $visitIndex = null
// Appointments ; create() garde sa signature et délègue
/** @param array{visits: non-empty-list<array{startsAt: DateTimeImmutable, services: non-empty-list<array{serviceId: string, hasRealdeals: bool}>}>, firstName: ?string, lastName: string, email: string, phone: string, comment: ?string} $input
 *  @return array{visits: non-empty-list<non-empty-list<Appointment>>, customer: Customer} visites triées par heure */
public function book(array $input, DateTimeImmutable $now): array;
```

- [ ] **Step 1 : tests qui échouent** (soin `sourcils` comme en tâche 2) :
  - `testBooksServicesInARowAsOneVisit` : 08:00 et 08:40, même `visitId`, `bookingId` nul, commentaire sur les deux lignes, deux lignes d'activité ;
  - `testBooksSeveralDatesTogether` : même `bookingId`, `visitId` nul pour une date à un seul soin ;
  - `testASingleServiceKeepsNoLink` : les deux colonnes nulles ;
  - `testRecordsNothingWhenOneDateIsTaken` : seconde date occupée → `SLOT_UNAVAILABLE`, `visitIndex === 1`, 0 ligne dans `appointment`, `customer` et `appointment_activity` pour cette personne ;
  - `testRefusesTwoDatesThatOverlap` : 08:00 et 08:15 → `visitIndex === 1` ;
  - `testAcceptsTwoVisitsOnTheSameDay` : 08:00 et 14:00 ;
  - `testRefusesAVisitAcrossTheMiddayBreak` : `svc` + `sourcils` à 10:00 ;
  - `testAVoucherLimitsOnlyItsVisit` : bon échu avant la date → `REALDEALS_UNAVAILABLE` avec l'index ; le même soin sans bon à cette date passe.

  Dans `ConcurrencyTest`, sur le modèle existant : deux réservations simultanées de la même suite de deux soins → une aboutit, l'autre rend `SLOT_UNAVAILABLE`, exactement deux lignes en base.

- [ ] **Step 2 :** `PHPUNIT 'AppointmentsTest|ConcurrencyTest'` → les nouveaux échouent.
- [ ] **Step 3 : implémenter** `book`. Pour chaque visite dans l'ordre reçu : recalcul des heures, puis insertion ; le calcul suivant voit donc la précédente. `visitIndex` est l'indice **reçu**, pas l'indice trié.
- [ ] **Step 4 :** `pnpm api:check` → vert.
- [ ] **Step 5 : commit** `feat(api): réserver plusieurs soins et dates, tout ou rien`

### Task 5 : `POST /api/bookings`

**Files :** Modify `api/src/Http/Controller/BookingController.php`, `VisitInput.php`, `api/src/Http/Input.php`, `Messages.php`, `docs/api.md`. Test `api/tests/Http/BookingApiTest.php`.

**Interfaces**

- Consumes : `Appointments::book`, `Notifier::bookingConfirmed`, `Calendar::visits`.
- Produces — nouvelle forme, l'ancienne et sa réponse `appointment` restant identiques :

```jsonc
// requête : visits remplace serviceId, startsAt, hasRealdeals
{ "visits": [{ "startsAt": "…Z", "services": [{ "serviceId": "svc", "hasRealdeals": false }] }], "email": "…" }
// 201
{ "ok": true, "message": "Votre rendez-vous est confirmé.", "booking": {
  "visits": [{ "dateLabel": "…", "startsAt": "…", "endsAt": "…", "priceLabel": "180 CHF",
               "services": [{ "serviceId": "svc", "serviceLabel": "Visage — Soin éclat", "timeLabel": "08:00", "priceLabel": "90 CHF" }] }],
  "calendar": "BEGIN:VCALENDAR…", "confirmationEmailTo": "…" } }
// 409
{ "ok": false, "reason": "SLOT_CONFLICT", "visitIndex": 1, "message": "…" }
{ "ok": false, "reason": "PACKAGE_AVAILABLE", "visitIndex": 0, "serviceId": "svc", "redirectPath": "…", "message": "…" }
```

- [ ] **Step 1 : tests qui échouent :**
  - `testConfirmsSeveralDatesWithOneMessage` : 201, deux visites, `['booking:2']` dans le notifier ;
  - `testNamesTheDateThatWasJustTaken` : message `Mardi 5 janvier à 14:00 vient d’être pris. Choisissez une autre heure, le reste est gardé.` avec la date du test, `visitIndex` correct. Avec une seule date, garder `Messages::SLOT_TAKEN` ;
  - `testNamesTheServiceCoveredByAPackage` : deux soins, un couvert → 409, `serviceId`, aucune ligne créée. Avec un seul soin et une seule date, réponse identique à aujourd'hui ;
  - `testRefusesTooManyOrRepeatedChoices` : quatre soins, doublon, cinq dates, liste vide → 422, `UNKNOWN` ;
  - `testAWholeBookingCountsAsOneAttempt` : cinq réservations de deux dates passent, la sixième rend 429 ;
  - `testStillAcceptsTheSingleServiceForm` : l'ancienne forme rend `appointment`.
- [ ] **Step 2 :** `PHPUNIT BookingApiTest` → les nouveaux échouent.
- [ ] **Step 3 : implémenter.** Message du forfait : `« {soin} » est compris dans votre forfait. Retirez-le ici, puis réservez-le avec votre forfait.` `redirectPath` y mène vers ce soin et cette heure.
- [ ] **Step 4 :** documenter requête, réponse, `services`, `vouchers`, `busy` et `visit` dans `docs/api.md`. `pnpm api:check` → vert.
- [ ] **Step 5 : commit** `feat(api): accepter plusieurs dates dans une réservation`

### Task 6 : Rappels et bilan par visite

**Files :** Modify `api/src/Mail/ScheduledMail.php`, `Outbox.php`, `Templates.php`. Test `api/tests/Mail/OutboxTest.php`.

**Interfaces — Produces :** `ScheduledMail::queueVisitReminder(PDO $pdo, Config $config, string $visitId, DateTimeImmutable $now): ?bool` (`true` mis en file, `false` déjà fait, `null` rien à rappeler) ; `Outbox::queue(…, ?string $visitSignature = null)`, gardée dans `payload`. La signature est la liste `id@startsAt` des soins confirmés.

- [ ] **Step 1 : tests qui échouent** (`now` = 16 août 06:00 UTC, comme les tests voisins) :
  - `testRemindsOncePerVisit` : visite de deux soins demain → `queued` 1, un message citant les deux ; second passage → `skipped` 1 ;
  - `testRebuildsAReminderWhenAServiceIsCancelledBeforeSending` : mettre en file, annuler le **premier** soin, vider la file deux fois → un seul message, sans le soin annulé ;
  - `testDropsTheReminderOfAFullyCancelledVisit` : aucun envoi, aucune ligne restante ;
  - `testDoesNotRemindForTheRestOfAVisitStartingSoon` : aujourd'hui, premier soin à 07:00 UTC, second à 08:30 UTC → `queued` 0 ;
  - `testCountsAVisitOnceInTheWeeklyDigest` : deux soins d'une visite passée + un seul → `visitCount` 2 ; montant et temps additionnent les trois ; semaine suivante et absences comptées aussi par visite.
- [ ] **Step 2 :** `PHPUNIT OutboxTest` → les nouveaux échouent.
- [ ] **Step 3 : implémenter.** Décider sur l'heure du premier soin confirmé de la visite, pas ligne par ligne. Clé : `appointment-reminder/visit/{visitId}/{début ISO}`. À l'envoi, si la signature a changé : supprimer la ligne puis `queueVisitReminder`. Compter avec `COALESCE(visitId, id)`.
- [ ] **Step 4 :** `pnpm api:check` → vert.
- [ ] **Step 5 : commit** `feat(emails): un seul rappel par visite`

### Task 7 : Déplacer et annuler depuis « Mes rendez-vous »

**Files :** Create `api/src/Reservation/VisitMover.php`. Modify `Appointments.php`, `Visit.php`, `CustomerController.php`, `Messages.php`, `docs/api.md`. Test `AppointmentsTest`, `CustomerApiTest`.

**Interfaces — Produces :**

```php
// Visit : durées enregistrées et échéance des bons pour une visite ;
// comportement actuel conservé pour un soin seul.
/** null si un soin n'est plus réservable. @param non-empty-list<Appointment> $members */
public static function moveRequest(PDO $pdo, array $members, string $from, string $to): ?WindowRequest;
final class VisitMover {
    /** Écrit les nouvelles heures dans l'ordre sûr, détache les soins non confirmés, synchronise les forfaits.
     *  @param non-empty-list<Appointment> $members @return non-empty-list<Appointment> avec previousStartsAt */
    public static function apply(PDO $pdo, array $members, DateTimeImmutable $startsAt): array;
}
// Appointments
/** @return non-empty-list<Appointment> */
public function move(string $appointmentId, string $customerId, DateTimeImmutable $startsAt, DateTimeImmutable $now): array;
/** @return array{cancelled: non-empty-list<Appointment>, kept: list<Appointment>} */
public function cancel(string $appointmentId, string $customerId, DateTimeImmutable $now, bool $wholeVisit = false): array;
```

`POST …/cancel` accepte `{ "scope": "visit" }` ; sans corps, un seul soin. Chaque rendez-vous de `GET /api/me` reçoit `visitId` ; `canChange`, `changeDeadlineLabel` et `calendar` décrivent toute sa visite.

- [ ] **Step 1 : tests qui échouent :**
  - `testMovesAVisitByAQuarterHourBothWays` : visite 08:00/08:30 (deux soins de 30 min) → 08:15/08:45, puis retour ;
  - `testTightensAVisitWithoutChangingItsStart` : trois soins, celui du milieu annulé, déplacement à la même heure → les deux restants se touchent ; le soin annulé a `visitId` nul ;
  - `testMovingOneDateLeavesTheOthersAlone` ;
  - `testCancelsOneServiceOrTheWholeVisit` : contenu de `cancelled` et `kept`, même `cancelledAt` pour toute une visite ;
  - `testTheDeadlineFollowsTheFirstService` : 23 h 30 avant le premier, 24 h 30 avant le dernier → déplacer et annuler le dernier sont refusés, `canChange` faux pour les deux ;
  - `testCannotTouchAVisitThatHasStarted` : premier soin passé, second à venir → refus ;
  - `CustomerApiTest` : `scope: visit` envoie `visit-cancelled:2/0`, sans corps `visit-cancelled:1/1` ; un soin seul envoie les messages actuels ; la visite de quelqu'un d'autre rend 409.
- [ ] **Step 2 :** `PHPUNIT 'AppointmentsTest|CustomerApiTest'` → les nouveaux échouent.
- [ ] **Step 3 : implémenter.** Relire les membres `FOR UPDATE` après `BookingLock`. Activité et audit : une ligne par soin. Adapter les tests existants au retour en liste, sans changer leurs attentes.
- [ ] **Step 4 :** `docs/api.md`, puis `pnpm api:check` → vert.
- [ ] **Step 5 : commit** `feat(api): déplacer et annuler une visite entière`

### Task 8 : Déplacer, annuler, noter une absence côté admin

**Files :** Modify `AdminAppointments.php`, `AppointmentStatus.php`, `AdminAgendaController.php`, `AdminController.php`, `docs/api.md`. Test `AdminAgendaApiTest`, `AdminApiTest`.

**Interfaces**

- Consumes : `VisitMover::apply`, `Visit::members`, `Notifier::visit*`.
- Produces : champ `scope: "visit" | "service"` dans `/cancel`, `/status`, `/move` et `?scope=` pour `GET /reschedule`. Absent = `service`. `AdminAppointments::cancel` rend `array{cancelled, kept}`, `reschedule` une liste, tous deux avec un paramètre final `bool $wholeVisit = false`.

- [ ] **Step 1 : tests qui échouent :**
  - déplacer la visite : les deux soins bougent, un message ;
  - déplacer un seul soin : son `visitId` devient nul, l'autre ne bouge pas ;
  - `expectedStartsAt` périmé → `CHANGED`, rien ne bouge ;
  - annuler et noter une absence, dans les deux portées ;
  - annuler un soin, déplacer la visite, rétablir le soin : il revient à son ancienne heure, seul ;
  - rétablir avec `scope: visit` n'agit que sur le soin demandé.
- [ ] **Step 2 :** `PHPUNIT 'AdminAgendaApiTest|AdminApiTest'` → les nouveaux échouent.
- [ ] **Step 3 : implémenter.** Avec un trou dans la visite, l'heure actuelle reste proposée pour permettre de resserrer ; sinon elle est masquée comme aujourd'hui.
- [ ] **Step 4 :** `docs/api.md`, `pnpm api:check` → vert.
- [ ] **Step 5 : commit** `feat(admin): agir sur toute une visite`

### Task 9 : Lire et corriger une visite côté admin

**Files :** Modify `AdminAppointments.php` (`save`), `AdminAgendaController.php`, `AdminController.php`, `AdminEmails.php` (`deliveries`), `AdminCustomers.php`, `docs/api.md`. Test `AdminAgendaApiTest`, `AdminApiTest`, `AdminCustomersApiTest`.

**Interfaces — Produces :** `visitId: string | null` dans chaque rendez-vous de `/admin/agenda` ; dans `/admin/appointments/{id}`, `visit: { id, serviceLabel, startsAt, status }[]`, les **autres** soins de la visite, annulés compris.

- [ ] **Step 1 : tests qui échouent :**
  - corriger nom, téléphone et e-mail d'un soin les corrige sur tous les soins confirmés de la visite ;
  - changer l'heure depuis le formulaire met `visitId` à nul ; changer de soin le garde ;
  - corriger le téléphone d'un soin à 14:20 rend 200 ; passer ce soin à 14:25 rend 400 (`QUARTER_ONLY`) ;
  - remplacer un soin par un plus long demande confirmation de la superposition avec le soin suivant ;
  - la page du second soin liste la confirmation rattachée au premier, y compris depuis une autre date de la même réservation ;
  - fiche d'un client : une visite passée de deux soins compte une visite ; le soin habituel compte toujours les soins.
- [ ] **Step 2 :** `PHPUNIT 'AdminAgendaApiTest|AdminApiTest|AdminCustomersApiTest'` → les nouveaux échouent.
- [ ] **Step 3 : implémenter.** La règle du quart d'heure ne s'applique que si l'heure change. `deliveries` : envois de la même visite, plus `BOOKING_CONFIRMATION` du même `bookingId`.
- [ ] **Step 4 :** `docs/api.md`, `pnpm api:check` → vert.
- [ ] **Step 5 : commit** `feat(admin): montrer et corriger une visite`

### Task 10 : État du parcours et calendrier extrait

**Files :** Create `src/lib/reservation/visits.ts`, `src/components/reservation/use-visit-calendar.ts`. Modify `src/components/reservation/reservation-wizard.tsx`, `src/lib/actions/reservation.ts`. Test `tests/reservation/visits.test.ts`.

**Interfaces — Produces :**

```ts
export const MAX_VISIT_SERVICES = 3
export const MAX_BOOKING_VISITS = 4
export interface ServiceChoice { serviceId: string; hasRealdeals: boolean }
export interface VisitDraft { services: ServiceChoice[]; startsAt: string; offsets: number[] }
/** Ajouter ou retirer un soin efface toujours l'heure. */
export const addService = (visit: VisitDraft, serviceId: string): VisitDraft
export const removeService = (visit: VisitDraft, serviceId: string): VisitDraft
/** Mêmes soins, sans heure ni bon. */
export const nextVisit = (visit: VisitDraft): VisitDraft
export const sortVisits = (visits: VisitDraft[]): VisitDraft[]
/** Paramètres `services`, `vouchers`, `busy` ; sert aussi de clé de cache. */
export const availabilityParams = (visit: VisitDraft, others: VisitDraft[]): Record<string, string>
/** Heure de chaque soin : début + décalage. */
export const serviceStarts = (visit: VisitDraft): Date[]
// actions/reservation.ts
getPublicWeekAvailability(params: Record<string, string>, fromDateKey: string): Promise<{ days: Record<string, DayAvailability>; visit: { offsets: number[]; durationMinutes: number } | null }>
getNextPublicAvailableSlot(params: Record<string, string>, fromDateKey: string): Promise<NextAvailableSlot | null>
createPublicBooking(input): Promise<BookingResult> // BookingResult.booking, visitIndex, serviceId ; remplace createPublicAppointment
// use-visit-calendar.ts
useVisitCalendar({ params, active, minDate, maxDate, startsAt, onStartsAtChange })
// rend les props de WeekAvailabilityPicker, nextSlotNotice, isOnRequestSlot, visitTimings
```

- [ ] **Step 1 : tests Vitest qui échouent** : ajout au-delà de trois et doublon sans effet ; ajout et retrait vident `startsAt` ; `nextVisit` retire les bons ; `availabilityParams` rend `busy=2026-08-10T07:00:00.000Z~svc.sourcils` ; `serviceStarts` avec `[0, 40]` rend 08:00 et 08:40 ; tri par heure.
- [ ] **Step 2 :** `pnpm vitest run tests/reservation/visits.test.ts` → échoue.
- [ ] **Step 3 :** implémenter `visits.ts` → vert.
- [ ] **Step 4 :** déplacer dans `useVisitCalendar` l'état et les effets de calendrier du parcours **sans changer leur comportement** (cache de trois semaines, recherche automatique une fois par clé, réponses tardives ignorées, annonces). Le parcours envoie la nouvelle forme avec une visite d'un soin. Les demandes de dernière minute gardent `createLateRequest`.
- [ ] **Step 5 :** `pnpm check:com` → vert, budgets de `verify-build` compris. Dans le navigateur intégré : réserver un soin, avec et sans bon, et une heure sur demande ; rien ne doit avoir changé à l'écran.
- [ ] **Step 6 : commit** `refactor(reservation): isoler le calendrier du parcours`

### Task 11 : Ajouter un soin

**Files :** Create `src/components/reservation/visit-services.tsx`. Modify `reservation-wizard.tsx`, `booking-done.tsx`, `confirmation-actions.tsx`, `src/lib/reservation/confirmation.ts`. Test `tests/reservation/visits.test.ts`, `confirmation.test.ts`.

**Interfaces — Produces :** `VisitServices({ services, choices, durationMinutes, onAdd, onRemove, onChange, onRealdealsChange })` ; `BookingDone` reçoit `booking` ou, pour les forfaits, `appointment` comme aujourd'hui.

- [ ] **Step 1 : test qui échoue** : `createAppointmentDetails` pour deux soins liste une ligne `08:00 …` par soin. Le cas d'un soin garde son texte actuel.
- [ ] **Step 2 : implémenter.** Textes exacts :
  - bouton `Ajouter un autre soin`, absent à trois soins et sur une heure à la demande ;
  - titre de la liste rouverte `Quel autre soin souhaitez-vous ?`, soins déjà pris retirés, retour au calendrier sans rien perdre ;
  - avec deux soins : `Retirer` par ligne et `1 h 30 en tout, 120 CHF` ; avec un seul : `Changer de soin`, sans total ;
  - aucune heure : `Rien d’assez long pour ces soins à la suite. Retirez un soin et prenez-le à une autre date, ou appelez Arzu.`
  - L'adresse de la page garde le premier soin choisi. Les soins réservés seulement avec un bon et sans bon coché bloquent le calendrier, comme aujourd'hui.
  - Relecture et écran final : chaque soin avec son heure, tous les formulaires à apporter, sans doublon.
- [ ] **Step 3 :** `pnpm check:com` → vert. Navigateur, en 375 px puis en large : un, deux, trois soins ; retirer le premier ; bon sur un seul soin ; semaine sans place ; clavier seul (le focus suit le titre).
- [ ] **Step 4 : commit** `feat(reservation): prendre plusieurs soins à la suite`

### Task 12 : Ajouter une date

**Files :** Create `src/components/reservation/chosen-visits.tsx`. Modify `reservation-wizard.tsx`, `booking-done.tsx`, `confirmation-actions.tsx`, `src/lib/reservation/visits.ts`. Test `tests/reservation/visits.test.ts`.

**Interfaces — Produces :** `ChosenVisits({ visits, services, onEdit?, onRemove })`, utilisé au calendrier et à la relecture ; dans `visits.ts`, `resolveConflict(visits: VisitDraft[], visitIndex: number | undefined): { editing: VisitDraft; others: VisitDraft[] } | null`, qui vide l'heure de la date en cause et garde les autres.

- [ ] **Step 1 : tests qui échouent** : `resolveConflict` avec l'indice 1 garde l'heure de l'indice 0, vide la sienne et garde ses soins ; `undefined` ou hors limites → `null`.
- [ ] **Step 2 : implémenter.** Textes exacts :
  - à côté de `Continuer` : `Ajouter une autre date`, visible une fois l'heure choisie, absent à quatre dates et sur une heure à la demande ;
  - titre `Quand voulez-vous revenir ?`, liste `Déjà choisi`, puis `Pour cette nouvelle date` ;
  - `Ne pas ajouter cette date` ramène à la relecture ou au calendrier sans rien perdre ;
  - dès deux dates : `Rien n’est réservé avant la confirmation.` ;
  - relecture : dates triées, chacune avec soins, heures, prix, `Modifier`, `Retirer` ; aucun total général ; bouton `Confirmer mes 2 rendez-vous` ;
  - conflit : message de l'API au-dessus du calendrier de la date en cause ; coordonnées gardées ;
  - soin compris dans un forfait : message de l'API avec `Retirer ce soin` et un lien `Réserver avec mon forfait` ; la redirection automatique reste réservée à un seul soin et une seule date.
  - L'agenda Google n'apparaît qu'avec une date. L'indice envoyé et `visitIndex` portent sur la même liste triée.
- [ ] **Step 3 :** `pnpm check:com` → vert. Navigateur : deux dates ; quatre dates ; retirer puis modifier une date ; provoquer un conflit en prenant l'heure depuis l'admin avant de confirmer ; vérifier un seul message dans Mailpit (`:8025`) et son fichier d'agenda.
- [ ] **Step 4 : commit** `feat(reservation): choisir plusieurs dates en une fois`

### Task 13 : « Mes rendez-vous » par visite

**Files :** Modify `src/pages/customer-area.tsx`, `src/components/reservation/customer-appointment-card.tsx`, `src/lib/actions/reservation.ts`, `src/lib/reservation/visits.ts`. Test `tests/reservation/visits.test.ts`.

**Interfaces — Produces :** `groupByVisit<T extends { id: string; visitId?: string | null }>(items: T[]): T[][]` (ordre conservé) ; `gapAfterCancelling(services: { id: string; startsAt: string; endsAt: string }[], id: string): number`, en minutes ; `cancelCustomerAppointment({ appointmentId, scope })`.

- [ ] **Step 1 : tests qui échouent** : regroupement, `visitId` absent ou nul → un groupe par rendez-vous ; annuler le soin du milieu de 60 min rend 60 ; annuler le premier ou le dernier rend 0.
- [ ] **Step 2 : implémenter.**
  - Une carte par visite à venir : date, soins avec leurs heures, prix de chacun. L'historique garde une ligne par soin, car chacun a son lien pour le reprendre.
  - `Annuler` avec plusieurs soins ouvre un choix : `Tout le rendez-vous`, puis chaque soin. Pour celui du milieu : `Il restera 1 h entre vos deux soins. Vous pourrez les rapprocher avec « Déplacer ».`
  - `Déplacer` : `Vos 2 soins se suivent à partir de cette heure.`
- [ ] **Step 3 :** `pnpm check:com` → vert. Navigateur : déplacer une visite de 15 min, annuler celui du milieu puis resserrer à la même heure, tout annuler, déplacer une seule des deux dates.
- [ ] **Step 4 : commit** `feat(client): gérer une visite de plusieurs soins`

### Task 14 : Écrans d'Arzu

**Files :** Modify `src/screens/admin/{agenda,appointment,appointment-reschedule}.tsx`, `src/pages/admin/{appointment,appointment-reschedule}.tsx`, `src/components/admin/{admin-week-grid,admin-day-list,appointment-status-actions,reschedule-form}.tsx`, `src/lib/admin/{agenda-timeline,dashboard-metrics}.ts`, `src/lib/actions/{admin,admin-agenda}.ts`. Test `tests/admin/agenda-timeline.test.ts`, `dashboard-metrics.test.ts`.

**Interfaces — Produces :** `AdminTimelineAppointment.visitLink: 'none' | 'start' | 'middle' | 'end'`, calculé sur les soins confirmés d'une même visite qui se suivent dans la journée.

- [ ] **Step 1 : tests qui échouent** : trois soins liés → `start`, `middle`, `end` ; soin seul → `none` ; un autre rendez-vous glissé dans le trou coupe le lien ; `buildDashboardMetrics` compte une visite de deux soins comme un rendez-vous, avec durée et montant additionnés.
- [ ] **Step 2 : implémenter.**
  - Agenda : blocs liés sans espace, avec un trait continu dans le système visuel existant ; lien aussi dit aux lecteurs d'écran (`Suivi de …`).
  - Page d'un rendez-vous : section `Dans la même visite`, un lien par soin, état affiché s'il n'est pas confirmé.
  - Déplacer : choix `Toute la visite` (par défaut) ou `Ce soin seulement`, transmis dans l'adresse (`?scope=`).
  - Annuler et absence : dialogue avec les deux portées, `Toute la visite` d'abord. Un soin seul garde les écrans actuels.
- [ ] **Step 3 :** `pnpm check:com` → vert. Navigateur, téléphone et large : agenda jour et semaine, chaque action dans ses deux portées.
- [ ] **Step 4 : commit** `feat(admin): afficher les visites dans l'agenda`

### Task 15 : Vérification et PR

**Files :** Modify `docs/recette.md`, `docs/vocabulaire.md` (entrée `visitId` → « la même visite »).

- [ ] **Step 1 :** `pnpm api:check`, `pnpm check:com`.
- [ ] **Step 2 :** `docker compose --profile preview up -d --build --wait preview`, puis `node scripts/smoke.mjs` → aucun échec.
- [ ] **Step 3 :** ajouter à `docs/recette.md` les parcours essayés aux tâches 10 à 14, et `cron.php reminders` lancé avec une visite de deux soins pour le lendemain → un seul message dans Mailpit.
- [ ] **Step 4 : commit** `docs: recette des réservations à plusieurs soins`
- [ ] **Step 5 :** pousser la branche et ouvrir la PR `feat: réserver plusieurs soins et plusieurs dates en une fois`, avec la liste de ce que Noé doit essayer à la main. Ne pas fusionner.

## Écarts avec le design

- Les heures prises par une date déjà choisie sont masquées par le serveur (`busy`), donc testées en PHPUnit et non en Vitest : le site ne décide jamais seul qu'une heure est libre.
- L'historique de « Mes rendez-vous » garde une ligne par soin.
