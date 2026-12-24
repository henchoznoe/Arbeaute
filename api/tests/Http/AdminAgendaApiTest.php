<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Http;

use Arbeaute\Admin\AdminData;
use Arbeaute\Database\Sql;
use DateTimeImmutable;
use Psr\Http\Message\ResponseInterface;

/**
 * Les rendez-vous qu'Arzu ajoute, modifie, répète, annule ou déplace, ses
 * superpositions et les demandes de dernière minute. L'horloge est au
 * dimanche 9 août 2026 ; le lundi est ouvert de 8 h à 11 h 30 et de 13 h 30 à
 * 18 h 30 (heure suisse, UTC+2).
 */
final class AdminAgendaApiTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->bookableInstitute();
        self::assertSame(204, $this->call('POST', '/api/admin/session', ['password' => 'mot-de-passe-de-test'])->getStatusCode());
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private static function form(array $overrides = []): array
    {
        return array_merge([
            'serviceId' => 'svc',
            'date' => '2026-08-10',
            'time' => '09:00',
            'firstName' => 'Léa',
            'lastName' => 'Müller',
            'email' => 'Lea@Example.ch',
            'phone' => '079 123 45 67',
            'comment' => '',
        ], $overrides);
    }

    public function testCreatesAnAppointmentAndConfirmsIt(): void
    {
        $response = $this->call('POST', '/api/admin/appointments', self::form());
        $body = self::json($response);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame('Le rendez-vous a été créé. Un e-mail part à lea@example.ch.', self::at($body, 'message'));
        self::assertSame(['confirmed:simple'], $this->notifier->sent);
        $row = Sql::rows($this->pdo, 'SELECT source, startsAt, allowsOverlap, customerId FROM appointment')[0] ?? [];
        self::assertSame(['ADMIN', '2026-08-10 07:00:00.000', '0'], [self::str($row, 'source'), self::str($row, 'startsAt'), self::str($row, 'allowsOverlap')]);
        self::assertNotSame('', self::str($row, 'customerId'));
    }

    public function testRefusesIncompleteOrOffGridForms(): void
    {
        self::assertStringContainsString('Indiquez l’e-mail et le téléphone', self::str(self::json($this->call('POST', '/api/admin/appointments', self::form(['phone' => '']))), 'message'));
        self::assertStringContainsString('quart d’heure', self::str(self::json($this->call('POST', '/api/admin/appointments', self::form(['time' => '09:10']))), 'message'));
        self::assertStringContainsString('pas au bon format', self::str(self::json($this->call('POST', '/api/admin/appointments', self::form(['email' => 'pas-une-adresse']))), 'message'));
        self::assertSame(0, $this->rowCount('appointment'));
    }

    public function testAsksOnceBeforeAnOverlapOutsideOpeningHours(): void
    {
        $this->appointment('autre', '2026-08-10 17:00:00', '2026-08-10 18:00:00');

        // 19:15 heure suisse : après la fermeture, et par-dessus l'autre rendez-vous.
        $first = self::json($this->call('POST', '/api/admin/appointments', self::form(['time' => '19:15'])));
        self::assertTrue(self::at($first, 'needsOutsideHoursConfirmation'));
        self::assertTrue(self::at($first, 'needsOverlapConfirmation'));
        self::assertSame('Ce rendez-vous tombe hors ouverture, ou se superpose à une fermeture. Il se superpose au rendez-vous de 19:00.', self::at($first, 'message'));

        $confirmed = self::json($this->call('POST', '/api/admin/appointments', self::form(['time' => '19:15', 'acknowledgeOutsideHours' => true, 'acknowledgeOverlap' => true])));
        self::assertTrue(self::at($confirmed, 'ok'));
        self::assertSame(1, $this->rowCount('appointment', 'allowsOverlap = 1'));
        self::assertSame(1, self::at(self::json($this->call('GET', '/api/admin/session')), 'attention.conflictGroupCount'));
    }

    public function testAnEditWritesOnlyWhenTheTimeOrTheCareChanges(): void
    {
        $id = self::str(self::json($this->call('POST', '/api/admin/appointments', self::form())), 'appointmentId');
        $this->notifier->sent = [];

        $renamed = self::json($this->call('POST', "/api/admin/appointments/{$id}", self::form(['firstName' => 'Léane'])));
        self::assertSame('Le rendez-vous a été mis à jour.', self::at($renamed, 'message'));
        self::assertSame([], $this->notifier->sent);

        $this->call('POST', "/api/admin/appointments/{$id}", self::form(['time' => '10:00']));
        self::assertSame(['rescheduled'], $this->notifier->sent);
        self::assertSame('2026-08-10 08:00:00.000', Sql::scalar($this->pdo, 'SELECT startsAt FROM appointment'));
        self::assertSame(2, $this->rowCount('audit_event', "entityType = 'APPOINTMENT' AND action = 'UPDATED' AND changes LIKE '%identityChanged%'"));

        $detail = self::json($this->call('GET', "/api/admin/appointments/{$id}"));
        self::assertSame(['svc'], array_column(self::arrayAt($detail, 'services'), 'id'));
    }

    public function testCancelsAConfirmedAppointmentOnce(): void
    {
        $id = self::str(self::json($this->call('POST', '/api/admin/appointments', self::form())), 'appointmentId');

        self::assertStringStartsWith('Le rendez-vous a été annulé.', self::str(self::json($this->call('POST', "/api/admin/appointments/{$id}/cancel")), 'message'));
        self::assertSame(409, $this->call('POST', "/api/admin/appointments/{$id}/cancel")->getStatusCode());
        self::assertSame(1, $this->rowCount('appointment', "status = 'CANCELLED' AND cancelledAt IS NOT NULL"));
        self::assertSame(['confirmed:simple', 'cancelled'], $this->notifier->sent);
    }

    public function testPreviewsThenCreatesASeriesAllOrNothing(): void
    {
        $this->appointment('pris', '2026-08-24 07:00:00', '2026-08-24 08:00:00');
        $series = self::form(['occurrenceCount' => 3, 'intervalWeeks' => 1]);

        $preview = self::json($this->call('POST', '/api/admin/appointment-series/preview', $series));
        self::assertSame('1 occurrence est en conflit.', self::at($preview, 'message'));
        self::assertSame(['2026-08-10', '2026-08-17', '2026-08-24'], array_column(self::arrayAt($preview, 'preview.occurrences'), 'date'));
        self::assertSame('09:00', self::at($preview, 'preview.occurrences.2.conflictTime'));

        self::assertSame(409, $this->call('POST', '/api/admin/appointment-series', $series)->getStatusCode());
        self::assertSame(1, $this->rowCount('appointment'));

        $this->pdo->exec("DELETE FROM appointment WHERE id = 'pris'");
        $created = self::json($this->call('POST', '/api/admin/appointment-series', $series));
        self::assertSame('3 rendez-vous ont été créés. Un e-mail part à lea@example.ch.', self::at($created, 'message'));
        self::assertSame(['series:3'], $this->notifier->sent);
        self::assertSame(400, $this->call('POST', '/api/admin/appointment-series/preview', self::form(['occurrenceCount' => 30, 'intervalWeeks' => 1]))->getStatusCode());
    }

    public function testPrefillsTheNewAppointmentForm(): void
    {
        $id = self::str(self::json($this->call('POST', '/api/admin/appointments', self::form())), 'appointmentId');

        $empty = self::json($this->call('GET', '/api/admin/appointment-form'));
        self::assertSame('2026-08-09', self::at($empty, 'date'));
        self::assertNull(self::at($empty, 'time'));
        self::assertSame('svc', self::at($empty, 'appointment.serviceId'));

        $duplicate = self::json($this->call('GET', "/api/admin/appointment-form?duplicate={$id}&date=2026-08-17&time=14:00"));
        self::assertSame('duplicate', self::at($duplicate, 'mode'));
        self::assertSame(['Léa', 'lea@example.ch', '14:00'], [self::at($duplicate, 'appointment.firstName'), self::at($duplicate, 'appointment.email'), self::at($duplicate, 'time')]);
        self::assertSame(404, $this->call('GET', '/api/admin/appointment-form?customerPackageId=inconnu')->getStatusCode());
    }

    public function testMovesToAnOfferedHourAndRefusesAStaleScreen(): void
    {
        $id = self::str(self::json($this->call('POST', '/api/admin/appointments', self::form())), 'appointmentId');
        $this->notifier->sent = [];

        $options = self::json($this->call('GET', "/api/admin/appointments/{$id}/reschedule"));
        self::assertTrue(self::at($options, 'confirmed'));
        self::assertSame('2026-08-10', self::at($options, 'from'));
        // L'heure actuelle n'est pas proposée, ses voisines le sont.
        self::assertSame(['08:45', '09:15'], array_slice(array_column(self::arrayAt($options, 'days.2026-08-10.slots'), 'label'), 3, 2));
        self::assertSame('CLOSED', self::at($options, 'days.2026-08-16.state'));

        $stale = $this->call('POST', "/api/admin/appointments/{$id}/move", ['expectedStartsAt' => '2026-08-10T06:00:00.000Z', 'startsAt' => '2026-08-10T12:00:00.000Z']);
        self::assertSame(409, $stale->getStatusCode());
        self::assertStringContainsString('a changé', self::str(self::json($stale), 'message'));

        $closed = $this->call('POST', "/api/admin/appointments/{$id}/move", ['expectedStartsAt' => '2026-08-10T07:00:00.000Z', 'startsAt' => '2026-08-10T10:00:00.000Z']);
        self::assertStringContainsString('n’est plus disponible', self::str(self::json($closed), 'message'));

        $moved = self::json($this->call('POST', "/api/admin/appointments/{$id}/move", ['expectedStartsAt' => '2026-08-10T07:00:00.000Z', 'startsAt' => '2026-08-10T12:00:00.000Z']));
        self::assertStringStartsWith('Le rendez-vous est déplacé. Un e-mail part à lea@example.ch', self::str($moved, 'message'));
        self::assertSame(['rescheduled'], $this->notifier->sent);
        self::assertSame(1, $this->rowCount('audit_event', "action = 'RESCHEDULED'"));
    }

    public function testListsUpcomingConflictsWithTheirAppointments(): void
    {
        $this->appointment('a', '2026-08-10 07:00:00', '2026-08-10 08:00:00', ['allowsOverlap' => 1, 'customerFirstName' => 'Anne']);
        $this->appointment('b', '2026-08-10 07:30:00', '2026-08-10 08:30:00', ['customerFirstName' => 'Béa']);

        $body = self::json($this->call('GET', '/api/admin/conflicts'));
        self::assertSame([['a', 'b']], self::at($body, 'groups'));
        self::assertSame(['a', 'b'], array_column(self::arrayAt($body, 'appointments'), 'id'));

        $options = self::json($this->call('GET', '/api/admin/appointments/a/reschedule'));
        self::assertSame('Béa Dupont', self::at($options, 'conflicts.0.name'));
    }

    public function testAcceptsOrDeclinesALateRequest(): void
    {
        $this->settings(['lateRequestsEnabled' => 1]);
        $this->clock->now = new DateTimeImmutable('2026-08-10T06:00:00.000Z');
        $this->cookies = [];
        $this->call('POST', '/api/late-requests', ['startsAt' => '2026-08-10T08:00:00.000Z'] + self::bookingBody());
        $this->call('POST', '/api/late-requests', ['startsAt' => '2026-08-10T12:00:00.000Z'] + self::bookingBody());
        $this->call('POST', '/api/admin/session', ['password' => 'mot-de-passe-de-test']);
        $this->notifier->sent = [];

        $list = self::json($this->call('GET', '/api/admin/late-requests'));
        $ids = array_map(static fn (mixed $id): string => is_string($id) ? $id : '', array_column(self::arrayAt($list, 'requests'), 'id'));
        self::assertCount(2, $ids);
        self::assertSame('Müller', self::at($list, 'requests.0.customer.lastName'));

        $accepted = self::json($this->call('POST', "/api/admin/late-requests/{$ids[0]}/accept"));
        self::assertSame('Le rendez-vous est créé. La confirmation part à lea@example.ch.', self::at($accepted, 'message'));
        self::assertSame(409, $this->call('POST', "/api/admin/late-requests/{$ids[0]}/accept")->getStatusCode());

        $declined = self::json($this->call('POST', "/api/admin/late-requests/{$ids[1]}/decline", ['declineReason' => 'Complet ce jour-là']));
        self::assertSame('La demande est refusée. Le message part à lea@example.ch.', self::at($declined, 'message'));
        self::assertSame(['confirmed:simple', 'late-request-declined'], $this->notifier->sent);
        self::assertSame('Complet ce jour-là', Sql::scalar($this->pdo, "SELECT declineReason FROM appointment_request WHERE status = 'DECLINED'"));
    }

    public function testListsFreeHoursForANewAppointment(): void
    {
        $this->appointment('autre', '2026-08-10 06:00:00', '2026-08-10 07:00:00');

        $body = self::json($this->call('GET', '/api/admin/free-hours?serviceId=svc&date=2026-01-01'));
        // Une date passée revient à aujourd'hui, un dimanche fermé.
        self::assertSame('2026-08-09', self::at($body, 'from'));
        self::assertSame('CLOSED', self::at($body, 'days.2026-08-09.state'));
        self::assertSame('09:00', self::at($body, 'days.2026-08-10.slots.0.label'));

        self::assertSame(404, $this->call('GET', '/api/admin/free-hours?serviceId=inconnu&date=2026-08-10')->getStatusCode());
        self::assertSame(400, $this->call('GET', '/api/admin/free-hours?serviceId=svc&date=demain')->getStatusCode());
        $this->cookies = [];
        self::assertSame(401, $this->call('GET', '/api/admin/free-hours?serviceId=svc&date=2026-08-10')->getStatusCode());
    }

    /** Une visite de deux demi-heures à la suite, à partir de 8 h heure suisse. */
    private function visit(): void
    {
        $shared = ['customerId' => $this->customer(), 'customerEmail' => 'lea@example.ch', 'serviceDurationMinutes' => 30, 'visitId' => 'v'];
        $this->appointment('a', '2026-08-10 06:00:00', '2026-08-10 06:30:00', $shared);
        $this->appointment('b', '2026-08-10 06:30:00', '2026-08-10 07:00:00', $shared);
    }

    /** @return array<string, string> heure, état et visite de chaque soin */
    private function states(): array
    {
        $states = [];
        foreach (Sql::rows($this->pdo, 'SELECT id, startsAt, status, visitId FROM appointment ORDER BY id') as $row) {
            $states[self::str($row, 'id')] = substr(self::str($row, 'startsAt'), 11, 5) . ' ' . self::str($row, 'status') . ' ' . self::str($row, 'visitId');
        }

        return $states;
    }

    /** @param array<string, mixed> $extra */
    private function moveTo(string $id, string $expected, string $startsAt, array $extra = []): ResponseInterface
    {
        return $this->call('POST', "/api/admin/appointments/{$id}/move", ['expectedStartsAt' => "2026-08-10T{$expected}:00.000Z", 'startsAt' => "2026-08-10T{$startsAt}:00.000Z"] + $extra);
    }

    public function testMovesAWholeVisitFromAnyOfItsServices(): void
    {
        $this->visit();
        // Mis de côté depuis : Arzu déplace quand même, avec les durées d'alors.
        $this->pdo->exec("UPDATE service SET isBookable = 0, durationMinutes = 90 WHERE id = 'svc'");

        $options = self::json($this->call('GET', '/api/admin/appointments/b/reschedule?scope=visit'));
        self::assertSame(['2026-08-10T06:30:00.000Z', '2026-08-10T06:00:00.000Z'], [self::at($options, 'appointment.startsAt'), self::at($options, 'visitStartsAt')]);
        // 8 h, l'arrivée actuelle, n'est pas proposée ; la dernière heure du matin laisse la place des deux soins.
        $labels = array_column(self::arrayAt($options, 'days.2026-08-10.slots'), 'label');
        self::assertSame('08:15', $labels[0]);
        self::assertContains('10:30', $labels);
        self::assertNotContains('10:45', $labels);

        $response = $this->moveTo('b', '06:30', '06:15', ['scope' => 'visit']);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame(['a' => '06:15 CONFIRMED v', 'b' => '06:45 CONFIRMED v'], $this->states());
        self::assertSame(['visit-rescheduled:2'], $this->notifier->sent);
        self::assertSame(2, $this->rowCount('audit_event', "action = 'RESCHEDULED'"));
        // Deux soins déplacés d'un geste : une seule ligne d'historique.
        $history = self::json($this->call('GET', '/api/admin/activity?topic=appointments'));
        self::assertSame(1, self::at($history, 'totalCount'));
        self::assertSame([
            ['serviceName' => 'Soin', 'categoryName' => 'Visage', 'startsAt' => '2026-08-10T06:15:00.000Z', 'previousStartsAt' => '2026-08-10T06:00:00.000Z'],
            ['serviceName' => 'Soin', 'categoryName' => 'Visage', 'startsAt' => '2026-08-10T06:45:00.000Z', 'previousStartsAt' => '2026-08-10T06:30:00.000Z'],
        ], self::at($history, 'rows.0.group'));
    }

    public function testMovingOneServiceTakesItOutOfTheVisit(): void
    {
        $this->visit();
        $this->appointment('c', '2026-08-10 07:00:00', '2026-08-10 07:30:00', ['visitId' => 'v', 'status' => 'CANCELLED']);

        // Sans portée, comme un onglet ouvert avant la mise à jour.
        self::assertSame(200, $this->moveTo('b', '06:30', '12:00')->getStatusCode());
        self::assertSame(['a' => '06:00 CONFIRMED v', 'b' => '12:00 CONFIRMED ', 'c' => '07:00 CANCELLED v'], $this->states());
        self::assertSame(['rescheduled'], $this->notifier->sent);
    }

    public function testAStaleScreenMovesNothingOfTheVisit(): void
    {
        $this->visit();

        $stale = $this->moveTo('b', '06:00', '12:00', ['scope' => 'visit']);
        self::assertSame(409, $stale->getStatusCode());
        self::assertStringContainsString('a changé', self::str(self::json($stale), 'message'));
        self::assertSame(409, $this->moveTo('a', '06:00', '06:00', ['scope' => 'visit'])->getStatusCode());
        self::assertSame(['a' => '06:00 CONFIRMED v', 'b' => '06:30 CONFIRMED v'], $this->states());
        self::assertSame([], $this->notifier->sent);
    }

    public function testTightensAVisitWithAGapAtTheSameHour(): void
    {
        $this->visit();
        $this->pdo->exec("UPDATE appointment SET startsAt = '2026-08-10 08:00:00', endsAt = '2026-08-10 08:30:00' WHERE id = 'b'");

        $options = self::json($this->call('GET', '/api/admin/appointments/a/reschedule?scope=visit'));
        self::assertSame('08:00', self::at($options, 'days.2026-08-10.slots.0.label'));
        self::assertSame(200, $this->moveTo('a', '06:00', '06:00', ['scope' => 'visit'])->getStatusCode());
        self::assertSame(['a' => '06:00 CONFIRMED v', 'b' => '06:30 CONFIRMED v'], $this->states());
    }

    public function testMovesAVisitWhoseServicesOverlapOnPurpose(): void
    {
        // Le premier avance, le second recule : aucun ordre d'écriture n'évite l'ancienne place du premier.
        $this->appointment('a', '2026-08-10 06:30:00', '2026-08-10 07:30:00', ['visitId' => 'v']);
        $this->appointment('b', '2026-08-10 06:45:00', '2026-08-10 07:15:00', ['visitId' => 'v', 'serviceDurationMinutes' => 30, 'allowsOverlap' => 1]);
        $this->appointment('voisin', '2026-08-10 07:00:00', '2026-08-10 08:00:00', ['allowsOverlap' => 1, 'customerFirstName' => 'Anne']);

        // Une seule ligne pour ce voisin, qui touche les deux soins ; rien sur la visite elle-même.
        $conflicts = self::arrayAt(self::json($this->call('GET', '/api/admin/appointments/a/reschedule?scope=visit')), 'conflicts');
        self::assertSame(['Anne Dupont'], array_column($conflicts, 'name'));

        $this->pdo->exec("DELETE FROM appointment WHERE id = 'voisin'");
        $response = $this->moveTo('a', '06:30', '06:15', ['scope' => 'visit']);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame(['a' => '06:15 CONFIRMED v', 'b' => '07:15 CONFIRMED v'], $this->states());
        self::assertSame(0, $this->rowCount('appointment', 'allowsOverlap = 1'));
    }

    public function testCancelsOneServiceOrTheWholeVisit(): void
    {
        $this->visit();
        $shared = ['visitId' => 'w', 'serviceDurationMinutes' => 30];
        $this->appointment('c', '2026-08-10 12:00:00', '2026-08-10 12:30:00', $shared);
        $this->appointment('d', '2026-08-10 12:30:00', '2026-08-10 13:00:00', $shared);

        $one = self::json($this->call('POST', '/api/admin/appointments/a/cancel'));
        self::assertStringStartsWith('Le soin a été annulé. Le reste du rendez-vous est maintenu.', self::str($one, 'message'));
        $whole = self::json($this->call('POST', '/api/admin/appointments/d/cancel', ['scope' => 'visit']));
        self::assertStringStartsWith('Le rendez-vous a été annulé.', self::str($whole, 'message'));

        self::assertSame(['a' => '06:00 CANCELLED v', 'b' => '06:30 CONFIRMED v', 'c' => '12:00 CANCELLED w', 'd' => '12:30 CANCELLED w'], $this->states());
        self::assertSame(['visit-cancelled:1/1', 'visit-cancelled:2/0'], $this->notifier->sent);
        self::assertSame(1, Sql::int($this->pdo, "SELECT COUNT(DISTINCT cancelledAt) FROM appointment WHERE visitId = 'w'"));
        self::assertSame(3, $this->rowCount('audit_event', "action = 'CANCELLED'"));
        // Le soin seul, puis la visite entière.
        $history = self::json($this->call('GET', '/api/admin/activity?topic=appointments'));
        self::assertSame(2, self::at($history, 'totalCount'));
        $groups = array_map(static fn (mixed $row): int => count(self::arrayAt($row, 'group')), self::arrayAt($history, 'rows'));
        sort($groups);
        self::assertSame([0, 2], $groups);
    }

    public function testARestoredServiceComesBackAloneOnceItsVisitMoved(): void
    {
        $this->visit();
        $this->call('POST', '/api/admin/appointments/b/cancel');
        self::assertSame(200, $this->moveTo('a', '06:00', '12:00', ['scope' => 'visit'])->getStatusCode());

        self::assertSame(200, $this->call('POST', '/api/admin/appointments/b/status', ['targetStatus' => 'CONFIRMED'])->getStatusCode());
        self::assertSame(['a' => '12:00 CONFIRMED v', 'b' => '06:30 CONFIRMED '], $this->states());
    }

    /** @param array<string, mixed> $overrides */
    private function edit(string $id, array $overrides = []): ResponseInterface
    {
        return $this->call('POST', "/api/admin/appointments/{$id}", self::form($overrides + ['time' => '08:00', 'email' => 'cliente@example.ch']));
    }

    /** @return array<string, string> coordonnées et remarque de chaque soin */
    private function contacts(): array
    {
        $contacts = [];
        foreach (Sql::rows($this->pdo, 'SELECT id, customerFirstName, customerEmail, customerPhone, comment FROM appointment ORDER BY id') as $row) {
            $contacts[self::str($row, 'id')] = implode(' ', array_map(static fn (mixed $value): string => is_string($value) ? $value : '-', [$row['customerFirstName'], $row['customerEmail'], $row['customerPhone'], $row['comment']]));
        }

        return $contacts;
    }

    public function testCorrectingContactDetailsAppliesToTheWholeVisit(): void
    {
        $this->visit();

        $response = $this->edit('a', ['firstName' => 'Léane', 'comment' => 'Peau sensible']);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());

        self::assertSame(['a' => 'Léane cliente@example.ch +41791234567 Peau sensible', 'b' => 'Léane cliente@example.ch +41791234567 -'], $this->contacts());
        self::assertSame(['a' => '06:00 CONFIRMED v', 'b' => '06:30 CONFIRMED v'], $this->states());
        self::assertSame(2, $this->rowCount('audit_event', "entityType = 'APPOINTMENT' AND action = 'UPDATED' AND changes LIKE '%identityChanged%'"));
        self::assertSame([], $this->notifier->sent);

        // Sans rien changer, l'autre soin ne laisse pas de ligne.
        $this->edit('a', ['firstName' => 'Léane', 'comment' => 'Peau sensible']);
        self::assertSame(1, $this->rowCount('audit_event', "entityId = 'b'"));
    }

    public function testChangingTheVisitsCustomerLeavesCancelledServicesBehind(): void
    {
        $this->visit();
        $this->call('POST', '/api/admin/appointments/b/cancel');
        $this->appointment('c', '2026-08-10 07:00:00', '2026-08-10 07:30:00', ['customerId' => 'cus', 'customerEmail' => 'lea@example.ch', 'serviceDurationMinutes' => 30, 'visitId' => 'v']);

        self::assertSame(200, $this->edit('a', ['email' => 'autre@example.ch'])->getStatusCode());
        self::assertSame(200, $this->call('POST', '/api/admin/appointments/b/status', ['targetStatus' => 'CONFIRMED'])->getStatusCode());

        self::assertSame(['a' => '06:00 CONFIRMED v', 'b' => '06:30 CONFIRMED ', 'c' => '07:00 CONFIRMED v'], $this->states());
        self::assertSame(1, Sql::int($this->pdo, "SELECT COUNT(DISTINCT customerId) FROM appointment WHERE visitId = 'v'"));
        self::assertSame('cus', Sql::scalar($this->pdo, "SELECT customerId FROM appointment WHERE id = 'b'"));
        self::assertSame('- autre@example.ch +41791234567 -', str_replace('Léa', '-', $this->contacts()['c']));
    }

    /** La remarque appartient à la personne : elle ne passe pas dans la fiche d'une autre. */
    public function testChangingTheVisitsCustomerTakesNoRemarkAlong(): void
    {
        $this->visit();
        $this->pdo->exec("UPDATE appointment SET comment = 'Allergie au latex'");

        self::assertSame(200, $this->edit('a', ['email' => 'autre@example.ch', 'comment' => 'Vient avec sa mère'])->getStatusCode());

        self::assertSame(['a' => 'Léa autre@example.ch +41791234567 Vient avec sa mère', 'b' => 'Léa autre@example.ch +41791234567 Vient avec sa mère'], $this->contacts());
        self::assertSame(1, $this->rowCount('audit_event', "entityId = 'b' AND changes LIKE '%noteChanged%'"));
        AdminData::anonymize($this->pdo, 'cus', AdminData::anonymizationConfirmation(0));
        self::assertSame(0, $this->rowCount('appointment', "comment LIKE '%latex%'"));
    }

    public function testChangingTheTimeLeavesTheVisitButChangingTheCareDoesNot(): void
    {
        $this->visit();
        $this->service('autre', ['categoryId' => 'cat', 'durationMinutes' => 30]);

        self::assertSame(200, $this->edit('a', ['serviceId' => 'autre'])->getStatusCode());
        self::assertSame(['a' => '06:00 CONFIRMED v', 'b' => '06:30 CONFIRMED v'], $this->states());
        $untouched = $this->contacts()['b'];

        self::assertSame(200, $this->edit('a', ['time' => '14:00', 'firstName' => 'Léane'])->getStatusCode());
        self::assertSame(['a' => '12:00 CONFIRMED ', 'b' => '06:30 CONFIRMED v'], $this->states());
        self::assertSame($untouched, $this->contacts()['b']);
        self::assertSame(['rescheduled', 'rescheduled'], $this->notifier->sent);
    }

    public function testCorrectsAServiceThatStartsOffTheQuarterHour(): void
    {
        $this->appointment('a', '2026-08-10 12:20:00', '2026-08-10 12:50:00', ['customerId' => $this->customer(), 'serviceDurationMinutes' => 30]);

        $same = $this->edit('a', ['time' => '14:20']);
        self::assertSame(200, $same->getStatusCode(), (string) $same->getBody());
        foreach ([['time' => '14:25'], ['time' => '14:20', 'date' => '2026-08-17']] as $moved) {
            $response = $this->edit('a', $moved);
            self::assertSame(400, $response->getStatusCode());
            self::assertStringContainsString('quart d’heure', self::str(self::json($response), 'message'));
        }
        self::assertSame(400, $this->call('POST', '/api/admin/appointments', self::form(['time' => '14:20']))->getStatusCode());
    }

    public function testALongerCareAsksBeforeOverlappingTheNextService(): void
    {
        $this->visit();
        $this->service('long', ['categoryId' => 'cat', 'durationMinutes' => 60]);

        $response = $this->edit('a', ['serviceId' => 'long']);
        self::assertSame(409, $response->getStatusCode());
        self::assertTrue(self::at(self::json($response), 'needsOverlapConfirmation'));
        self::assertSame(200, $this->edit('a', ['serviceId' => 'long', 'acknowledgeOverlap' => true])->getStatusCode());
        self::assertSame(['a' => '06:00 CONFIRMED v', 'b' => '06:30 CONFIRMED v'], $this->states());
    }

    /** Le prix annoncé à la réservation vaut promesse : corriger un nom n'y touche pas. */
    public function testCorrectingDetailsKeepsTheBookedPriceAndDuration(): void
    {
        $id = self::str(self::json($this->call('POST', '/api/admin/appointments', self::form())), 'appointmentId');
        // Plus long au catalogue, le soin mordrait sur le suivant.
        $this->appointment('suivant', '2026-08-10 07:30:00', '2026-08-10 08:00:00');
        $this->pdo->exec("UPDATE service SET priceCents = 12000, durationMinutes = 45, name = 'Soin éclat plus' WHERE id = 'svc'");

        $corrected = $this->call('POST', "/api/admin/appointments/{$id}", self::form(['phone' => '079 765 43 21']));

        self::assertSame(200, $corrected->getStatusCode(), (string) $corrected->getBody());
        $booked = fn (): array => Sql::rows($this->pdo, 'SELECT serviceNameSnapshot, servicePriceCents, serviceDurationMinutes, endsAt FROM appointment WHERE id = ?', [$id])[0] ?? [];
        self::assertSame(['Soin éclat', '9000', '30', '2026-08-10 07:30:00.000'], array_map(strval(...), array_values(array_filter($booked(), is_scalar(...)))));

        // Un autre soin prend son propre prix.
        $this->service('autre', ['categoryId' => 'cat', 'durationMinutes' => 15, 'priceCents' => 5000]);
        $this->call('POST', "/api/admin/appointments/{$id}", self::form(['serviceId' => 'autre']));
        self::assertSame(['Soin autre', '5000', '15', '2026-08-10 07:15:00.000'], array_map(strval(...), array_values(array_filter($booked(), is_scalar(...)))));
    }

    public function testSaysWhyAPackageSessionCannotMovePastItsExpiry(): void
    {
        $this->customer();
        $this->insert('customer_package', ['id' => 'cp', 'customerId' => 'cus', 'packageNameSnapshot' => 'Cure', 'packagePriceCents' => 30000, 'sessionCountSnapshot' => 2, 'validityMonthsSnapshot' => 1, 'installmentCount' => 1]);
        $this->insert('customer_package_service', ['customerPackageId' => 'cp', 'serviceId' => 'svc']);
        foreach (['s1' => '2026-08-10', 's2' => '2026-08-17'] as $id => $day) {
            $this->appointment($id, "{$day} 07:00:00", "{$day} 07:30:00", ['customerId' => 'cus', 'serviceDurationMinutes' => 30]);
            $this->insert('package_session', ['id' => $id, 'customerPackageId' => 'cp', 'appointmentId' => $id]);
        }

        $response = $this->call('POST', '/api/admin/appointments/s2/move', ['expectedStartsAt' => '2026-08-17T07:00:00.000Z', 'startsAt' => '2026-09-21T07:00:00.000Z']);

        self::assertSame(409, $response->getStatusCode(), (string) $response->getBody());
        self::assertStringContainsString('fin du forfait', self::str(self::json($response), 'message'));
        self::assertSame(1, $this->rowCount('appointment', "id = 's2' AND startsAt = '2026-08-17 07:00:00'"));
    }

    public function testRefusesToAcceptARequestWhoseHourHasPassed(): void
    {
        $this->lateRequest('passee', '2026-08-08 08:00:00');

        $response = $this->call('POST', '/api/admin/late-requests/passee/accept');

        self::assertSame(409, $response->getStatusCode());
        self::assertStringContainsString('est passée', self::str(self::json($response), 'message'));
        self::assertSame(0, $this->rowCount('appointment'));
    }

    /** Au-delà de cinquante demandes, ce sont les plus anciennes qui s'effacent. */
    public function testListsWaitingRequestsFirstThenTheMostRecent(): void
    {
        for ($index = 0; $index < 50; $index++) {
            $this->lateRequest("vieille{$index}", sprintf('2025-01-01 %02d:%02d:00', intdiv($index, 4), $index % 4 * 15), $index % 2 === 0 ? 'PENDING' : 'DECLINED');
        }
        $this->lateRequest('refusee', '2026-08-08 08:00:00', 'DECLINED');
        $this->lateRequest('demain2', '2026-08-10 09:00:00');
        $this->lateRequest('demain1', '2026-08-10 08:00:00');

        $ids = array_column(self::arrayAt(self::json($this->call('GET', '/api/admin/late-requests')), 'requests'), 'id');

        self::assertCount(50, $ids);
        self::assertSame(['demain1', 'demain2', 'refusee', 'vieille49'], array_slice($ids, 0, 4));
    }

    private function lateRequest(string $id, string $startsAt, string $status = 'PENDING'): void
    {
        if ($this->rowCount('customer') === 0) {
            $this->customer();
        }
        $this->insert('appointment_request', ['id' => $id, 'serviceId' => 'svc', 'customerId' => 'cus', 'requestedStartsAt' => $startsAt, 'serviceNameSnapshot' => 'Soin éclat', 'servicePriceCents' => 9000, 'serviceDurationMinutes' => 30, 'status' => $status]);
    }

    public function testCreatesSeveralServicesInOneVisit(): void
    {
        $this->service('fil', ['categoryId' => 'cat', 'durationMinutes' => 20, 'name' => 'Lèvre', 'priceCents' => 1500]);
        $form = self::form(['extraServices' => [['serviceId' => 'fil', 'priceCents' => 1000]]]);

        $body = self::json($this->call('POST', '/api/admin/appointments', $form));
        self::assertSame('Le rendez-vous a été créé, avec ses 2 soins. Un e-mail part à lea@example.ch.', self::at($body, 'message'));
        self::assertSame(['booking:1'], $this->notifier->sent);
        $rows = Sql::rows($this->pdo, 'SELECT serviceId, startsAt, servicePriceCents, visitId, source FROM appointment ORDER BY startsAt');
        self::assertSame([['svc', '2026-08-10 07:00:00.000'], ['fil', '2026-08-10 07:30:00.000']], array_map(static fn (array $row): array => [$row['serviceId'], $row['startsAt']], $rows));
        self::assertSame(1000, $rows[1]['servicePriceCents'] ?? null);
        self::assertSame(1, Sql::int($this->pdo, 'SELECT COUNT(DISTINCT visitId) FROM appointment WHERE visitId IS NOT NULL'));
        self::assertSame(0, $this->rowCount('appointment', 'visitId IS NULL'));

        // 50 minutes : 11 h dépasse la fermeture de 11 h 30, 10 h 30 non.
        $days = self::json($this->call('GET', '/api/admin/free-hours?serviceId=svc&with=fil&date=2026-08-10'));
        $labels = array_column(self::arrayAt($days, 'days.2026-08-10.slots'), 'label');
        self::assertContains('10:30', $labels);
        self::assertNotContains('11:00', $labels);
    }

    public function testAsksBeforeTheSecondServiceOverlaps(): void
    {
        $this->service('fil', ['categoryId' => 'cat', 'durationMinutes' => 20]);
        $this->appointment('autre', '2026-08-10 07:30:00', '2026-08-10 08:00:00');
        $form = self::form(['extraServices' => [['serviceId' => 'fil']]]);

        $first = $this->call('POST', '/api/admin/appointments', $form);
        self::assertSame(409, $first->getStatusCode());
        self::assertSame('Il se superpose au rendez-vous de 09:30.', self::at(self::json($first), 'message'));
        self::assertSame(1, $this->rowCount('appointment'));

        self::assertSame(200, $this->call('POST', '/api/admin/appointments', [...$form, 'acknowledgeOverlap' => true])->getStatusCode());
        // Seul le soin qui en croise un autre porte la marque.
        self::assertSame('fil', Sql::scalar($this->pdo, 'SELECT serviceId FROM appointment WHERE allowsOverlap = 1'));

        foreach ([[['serviceId' => 'svc']], [['serviceId' => 'fil'], ['serviceId' => 'fil']], [['serviceId' => 'a'], ['serviceId' => 'b'], ['serviceId' => 'c']], 'fil'] as $extras) {
            self::assertSame(400, $this->call('POST', '/api/admin/appointments', self::form(['time' => '14:00', 'extraServices' => $extras]))->getStatusCode());
        }
    }
}
