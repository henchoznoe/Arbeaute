<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Http;

use Arbeaute\Admin\AdminAppointments;
use Arbeaute\Database\Sql;
use Arbeaute\Reservation\Availability\Slot;
use DateTimeImmutable;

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
        self::assertSame('Le rendez-vous a été créé. Envoi d’un e-mail à lea@example.ch prévu.', self::at($body, 'message'));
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
        self::assertSame('Ce rendez-vous tombe hors ouverture, ou se superpose à une fermeture. Il se superpose au rendez-vous de 19:00, temps d’installation et de rangement compris.', self::at($first, 'message'));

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
        self::assertStringContainsString('identityChanged', self::text(Sql::scalar($this->pdo, "SELECT changes FROM audit_event WHERE action = 'UPDATED' ORDER BY createdAt, id LIMIT 1")));

        $detail = self::json($this->call('GET', "/api/admin/appointments/{$id}"));
        self::assertSame(['svc'], array_column(self::arrayAt($detail, 'services'), 'id'));
    }

    public function testCancelsAConfirmedAppointmentOnce(): void
    {
        $id = self::str(self::json($this->call('POST', '/api/admin/appointments', self::form())), 'appointmentId');

        self::assertStringStartsWith('Le rendez-vous a été annulé.', self::str(self::json($this->call('POST', "/api/admin/appointments/{$id}/cancel")), 'message'));
        self::assertSame(409, $this->call('POST', "/api/admin/appointments/{$id}/cancel")->getStatusCode());
        self::assertSame(1, $this->rowCount('appointment', "status = 'CANCELLED' AND cancelledAt IS NOT NULL"));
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
        self::assertSame('3 rendez-vous ont été créés. Envoi d’un e-mail à lea@example.ch prévu.', self::at($created, 'message'));
        self::assertSame(['series:3'], $this->notifier->sent);
        self::assertSame(400, $this->call('POST', '/api/admin/appointment-series/preview', self::form(['occurrenceCount' => 30, 'intervalWeeks' => 1]))->getStatusCode());
    }

    public function testFindsCustomersByNameAddressOrPhoneAsItIsRead(): void
    {
        $this->call('POST', '/api/admin/appointments', self::form());

        foreach (['mull', 'LEA@', '079 123'] as $query) {
            $found = self::json($this->call('GET', '/api/admin/customers/search?q=' . rawurlencode($query)));
            self::assertSame('1 client trouvé.', self::at($found, 'message'), $query);
            self::assertSame('+41791234567', self::at($found, 'customers.0.phone'));
        }
        self::assertSame(400, $this->call('GET', '/api/admin/customers/search?q=a')->getStatusCode());
        self::assertSame('Aucun client trouvé.', self::at(self::json($this->call('GET', '/api/admin/customers/search?q=%25%25')), 'message'));
    }

    public function testPrefillsTheNewAppointmentForm(): void
    {
        $id = self::str(self::json($this->call('POST', '/api/admin/appointments', self::form())), 'appointmentId');

        $empty = self::json($this->call('GET', '/api/admin/appointment-form'));
        self::assertSame('2026-08-09', self::at($empty, 'date'));
        self::assertSame('02:15', self::at($empty, 'time'));
        self::assertSame('svc', self::at($empty, 'appointment.serviceId'));

        $duplicate = self::json($this->call('GET', "/api/admin/appointment-form?duplicate={$id}&date=2026-08-17&time=14:00"));
        self::assertSame('duplicate', self::at($duplicate, 'mode'));
        self::assertSame(['Léa', 'lea@example.ch', '14:00'], [self::at($duplicate, 'appointment.firstName'), self::at($duplicate, 'appointment.email'), self::at($duplicate, 'appointment.time')]);
        self::assertSame(404, $this->call('GET', '/api/admin/appointment-form?customerPackageId=inconnu')->getStatusCode());
    }

    public function testMovesToAnOfferedHourAndRefusesAStaleScreen(): void
    {
        $id = self::str(self::json($this->call('POST', '/api/admin/appointments', self::form())), 'appointmentId');
        $this->notifier->sent = [];

        $options = self::json($this->call('GET', "/api/admin/appointments/{$id}/reschedule"));
        self::assertTrue(self::at($options, 'confirmed'));
        self::assertSame('2026-08-10', self::at($options, 'from'));
        // Le même jour d'abord, l'heure la plus proche en tête.
        self::assertSame(['2026-08-10T06:45:00.000Z', '2026-08-10T07:15:00.000Z'], array_slice(array_column(self::arrayAt($options, 'slots'), 'startsAt'), 0, 2));

        $stale = $this->call('POST', "/api/admin/appointments/{$id}/move", ['expectedStartsAt' => '2026-08-10T06:00:00.000Z', 'startsAt' => '2026-08-10T12:00:00.000Z']);
        self::assertSame(409, $stale->getStatusCode());
        self::assertStringContainsString('a changé', self::str(self::json($stale), 'message'));

        $closed = $this->call('POST', "/api/admin/appointments/{$id}/move", ['expectedStartsAt' => '2026-08-10T07:00:00.000Z', 'startsAt' => '2026-08-10T10:00:00.000Z']);
        self::assertStringContainsString('n’est plus disponible', self::str(self::json($closed), 'message'));

        $moved = self::json($this->call('POST', "/api/admin/appointments/{$id}/move", ['expectedStartsAt' => '2026-08-10T07:00:00.000Z', 'startsAt' => '2026-08-10T12:00:00.000Z']));
        self::assertStringStartsWith('Le rendez-vous est déplacé. L’envoi d’un e-mail à lea@example.ch', self::str($moved, 'message'));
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
        self::assertFalse(self::at($body, 'conflicts.0.buffersOnly'));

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

    public function testRanksRescheduleSlotsSameDayClosestFirst(): void
    {
        $slot = static fn (string $iso): Slot => new Slot($iso, '', false);
        $ranked = AdminAppointments::rankRescheduleSlots(
            [$slot('2026-08-11T07:00:00.000Z'), $slot('2026-08-10T12:00:00.000Z'), $slot('2026-08-10T07:00:00.000Z'), $slot('2026-08-10T08:00:00.000Z')],
            new DateTimeImmutable('2026-08-10T07:00:00.000Z'),
        );

        self::assertSame(['2026-08-10T08:00:00.000Z', '2026-08-10T12:00:00.000Z', '2026-08-11T07:00:00.000Z'], array_map(static fn (Slot $s): string => $s->startsAt, $ranked));
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
