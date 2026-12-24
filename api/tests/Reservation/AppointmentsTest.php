<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Reservation;

use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Reservation\Appointment;
use Arbeaute\Reservation\Appointments;
use Arbeaute\Reservation\Customer;
use Arbeaute\Reservation\LocalTime;
use Arbeaute\Reservation\ReservationException;
use Arbeaute\Tests\Database\DatabaseTestCase;
use DateTimeImmutable;

/** Port de `tests/reservation/appointments.test.ts`, contre MariaDB. */
final class AppointmentsTest extends DatabaseTestCase
{
    private const string MONDAY_8 = '2026-08-10T06:00:00.000Z';

    private Appointments $appointments;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bookableInstitute();
        $this->appointments = new Appointments($this->pdo);
    }

    private static function at(string $iso): DateTimeImmutable
    {
        return new DateTimeImmutable($iso);
    }

    private static function earlySunday(): DateTimeImmutable
    {
        return self::at('2026-08-09T00:00:00.000Z');
    }

    /** @return array{serviceId: string, startsAt: DateTimeImmutable, hasRealdeals: bool, firstName: ?string, lastName: string, email: string, phone: string, comment: ?string} */
    private static function input(string $startsAt = self::MONDAY_8, bool $hasRealdeals = false): array
    {
        return ['serviceId' => 'svc', 'startsAt' => self::at($startsAt), 'hasRealdeals' => $hasRealdeals, 'firstName' => 'Léa', 'lastName' => 'Müller', 'email' => 'lea@example.ch', 'phone' => '079 123 45 67', 'comment' => null];
    }

    /**
     * @param non-empty-list<array{string, non-empty-list<string>}> $visits heure de début, puis soins
     * @param list<string> $vouchers soins pris avec un bon, à toutes les dates
     * @return array{visits: non-empty-list<array{startsAt: DateTimeImmutable, services: non-empty-list<array{serviceId: string, hasRealdeals: bool}>}>, firstName: ?string, lastName: string, email: string, phone: string, comment: ?string}
     */
    private static function booking(array $visits, array $vouchers = []): array
    {
        return [
            'visits' => array_map(static fn (array $visit): array => [
                'startsAt' => self::at($visit[0]),
                'services' => array_map(static fn (string $id): array => ['serviceId' => $id, 'hasRealdeals' => in_array($id, $vouchers, true)], $visit[1]),
            ], $visits),
            'firstName' => 'Léa', 'lastName' => 'Müller', 'email' => 'lea@example.ch', 'phone' => '079 123 45 67', 'comment' => 'Peau sensible',
        ];
    }

    /** Une heure avec dix minutes de préparation : enchaîné à `svc`, il commence 40 minutes après lui. */
    private function browService(): void
    {
        $this->service('sourcils', ['categoryId' => 'cat', 'durationMinutes' => 60, 'preparationMinutes' => 10]);
    }

    /**
     * @param list<Appointment> $visit
     * @return list<string>
     */
    private static function hours(array $visit): array
    {
        return array_map(static fn (Appointment $appointment): string => LocalTime::toIso($appointment->startsAt), $visit);
    }

    private function expectReservationError(string $reason, callable $work, ?int $visitIndex = null): void
    {
        try {
            $work();
            self::fail("{$reason} attendu.");
        } catch (ReservationException $exception) {
            self::assertSame($reason, $exception->reason);
            if ($visitIndex !== null) {
                self::assertSame($visitIndex, $exception->visitIndex);
            }
        }
    }

    public function testRecordsABookingWithItsActivityAndAuditInOneTransaction(): void
    {
        $result = $this->appointments->create(self::input(), self::earlySunday());
        $appointment = $result['appointment'];

        self::assertSame('Soin éclat', $appointment->serviceName);
        self::assertSame('Visage', $appointment->categoryName);
        self::assertSame(self::MONDAY_8, LocalTime::toIso($appointment->startsAt));
        self::assertSame('2026-08-10T06:30:00.000Z', LocalTime::toIso($appointment->endsAt));
        self::assertSame(1, $this->rowCount('appointment_activity', "type = 'CREATED' AND appointmentId = '{$appointment->id}'"));
        self::assertSame(1, $this->rowCount('audit_event', "entityType = 'APPOINTMENT' AND action = 'CREATED'"));
        self::assertSame($result['customer']->id, $appointment->customerId);
    }

    public function testRefusesTheSameHourTwice(): void
    {
        $this->appointments->create(self::input(), self::earlySunday());

        $this->expectReservationError('SLOT_UNAVAILABLE', fn () => $this->appointments->create(['email' => 'autre@example.ch'] + self::input(), self::earlySunday()));
        self::assertSame(1, $this->rowCount('appointment'));
    }

    public function testDoesNotRecordAnythingWhenTheSlotIsUnavailable(): void
    {
        $this->expectReservationError('SLOT_UNAVAILABLE', fn () => $this->appointments->create(self::input('2026-08-10T04:00:00.000Z'), self::earlySunday()));

        self::assertSame(0, $this->rowCount('appointment'));
        self::assertSame(0, $this->rowCount('appointment_activity'));
        self::assertSame(0, $this->rowCount('customer'));
    }

    public function testRefusesAnHourThatIsOnlyAvailableOnRequest(): void
    {
        $this->settings(['lateRequestsEnabled' => 1]);

        // Lundi 8 h, il est 6 h : l'heure n'est proposée que sur demande.
        $this->expectReservationError('SLOT_UNAVAILABLE', fn () => $this->appointments->create(self::input('2026-08-10T08:00:00.000Z'), self::at('2026-08-10T04:00:00.000Z')));
    }

    public function testKeepsTheRealdealsMarkerOnABookingMadeOnTheLastValidDay(): void
    {
        $this->pdo->exec("UPDATE service SET realdealsValidUntil = '2026-08-10', isVisible = 0 WHERE id = 'svc'");

        $appointment = $this->appointments->create(self::input(hasRealdeals: true), self::earlySunday())['appointment'];

        self::assertTrue($appointment->hasRealdeals);
        self::assertSame('2026-08-10', $appointment->realdealsValidUntil);
        self::assertSame(9000, $appointment->priceCents);
    }

    public function testRejectsAVoucherOnceTheOfferIsDisabledOrExpired(): void
    {
        foreach ([null, '2026-08-09'] as $validUntil) {
            Sql::run($this->pdo, "UPDATE service SET realdealsValidUntil = ? WHERE id = 'svc'", [$validUntil]);
            $this->expectReservationError('REALDEALS_UNAVAILABLE', fn () => $this->appointments->create(self::input(hasRealdeals: true), self::earlySunday()));
        }
        self::assertSame(0, $this->rowCount('appointment'));
    }

    public function testRecordsBothHoursWhenACustomerMovesAnAppointment(): void
    {
        $created = $this->appointments->create(self::input(), self::earlySunday());

        $moved = $this->appointments->move($created['appointment']->id, $created['customer']->id, self::at('2026-08-10T12:00:00.000Z'), self::earlySunday())[0];

        self::assertSame('2026-08-10T12:00:00.000Z', LocalTime::toIso($moved->startsAt));
        self::assertSame(self::MONDAY_8, $moved->previousStartsAt === null ? null : LocalTime::toIso($moved->previousStartsAt));
        $row = Sql::rows($this->pdo, "SELECT occupiedStartsAt, occupiedEndsAt FROM appointment WHERE id = ?", [$moved->id])[0] ?? [];
        self::assertSame(['2026-08-10 12:00:00.000', '2026-08-10 12:30:00.000'], [Row::string($row, 'occupiedStartsAt'), Row::string($row, 'occupiedEndsAt')]);
        $activity = Sql::rows($this->pdo, "SELECT appointmentStartsAt, previousAppointmentStartsAt FROM appointment_activity WHERE type = 'RESCHEDULED'")[0] ?? [];
        self::assertSame(['2026-08-10 12:00:00.000', '2026-08-10 06:00:00.000'], [Row::string($activity, 'appointmentStartsAt'), Row::string($activity, 'previousAppointmentStartsAt')]);
    }

    public function testRefusesToMoveTowardsAnOnRequestHourOrSomeoneElsesAppointment(): void
    {
        // Le rendez-vous du lundi suivant reste déplaçable ; lundi 8 h, à 8 heures
        // de là, n'est proposé que sur demande.
        $created = $this->appointments->create(self::input('2026-08-17T14:00:00.000Z'), self::earlySunday());
        $this->settings(['lateRequestsEnabled' => 1]);

        $this->expectReservationError('SLOT_UNAVAILABLE', fn () => $this->appointments->move($created['appointment']->id, $created['customer']->id, self::at(self::MONDAY_8), self::at('2026-08-09T22:00:00.000Z')));
        $this->expectReservationError('APPOINTMENT_UNAVAILABLE', fn () => $this->appointments->move($created['appointment']->id, 'someone-else', self::at('2026-08-10T15:00:00.000Z'), self::earlySunday()));
    }

    public function testRecordsACustomerCancellationUntilTheDeadline(): void
    {
        // Lundi à 8 h : la limite est vendredi à 8 h.
        $created = $this->appointments->create(self::input(), self::at('2026-08-01T00:00:00.000Z'));

        $this->expectReservationError('APPOINTMENT_UNAVAILABLE', fn () => $this->appointments->cancel($created['appointment']->id, $created['customer']->id, self::at('2026-08-07T06:00:00.000Z')));

        $cancelled = $this->appointments->cancel($created['appointment']->id, $created['customer']->id, self::at('2026-08-07T05:59:59.000Z'))['cancelled'][0];
        self::assertSame('CANCELLED', $cancelled->status);
        self::assertSame(1, $this->rowCount('appointment_activity', "type = 'CANCELLED'"));
        // L'heure redevient libre.
        $this->appointments->create(['email' => 'autre@example.ch'] + self::input(), self::earlySunday());
    }

    public function testBooksServicesInARowAsOneVisit(): void
    {
        $this->browService();

        $result = $this->appointments->book(self::booking([[self::MONDAY_8, ['svc', 'sourcils']]]), self::earlySunday());

        self::assertCount(1, $result['visits']);
        $visit = $result['visits'][0];
        self::assertSame([self::MONDAY_8, '2026-08-10T06:40:00.000Z'], self::hours($visit));
        self::assertSame(['svc', 'sourcils'], array_column($visit, 'serviceId'));
        self::assertNotNull($visit[0]->visitId);
        self::assertSame([$visit[0]->visitId, $visit[0]->visitId], array_column($visit, 'visitId'));
        self::assertSame([null, null], array_column($visit, 'bookingId'));
        self::assertSame(['Peau sensible', 'Peau sensible'], array_column($visit, 'comment'));
        self::assertSame([$result['customer']->id, $result['customer']->id], array_column($visit, 'customerId'));
        self::assertSame(2, $this->rowCount('appointment_activity', "type = 'CREATED'"));
        self::assertSame(2, $this->rowCount('audit_event', "entityType = 'APPOINTMENT' AND action = 'CREATED'"));
    }

    public function testBooksSeveralDatesTogether(): void
    {
        $this->browService();

        $visits = $this->appointments->book(self::booking([['2026-08-17T06:00:00.000Z', ['svc', 'sourcils']], [self::MONDAY_8, ['svc']]]), self::earlySunday())['visits'];

        // Reçues dans le désordre, rendues par heure.
        self::assertSame([[self::MONDAY_8], ['2026-08-17T06:00:00.000Z', '2026-08-17T06:40:00.000Z']], array_map(self::hours(...), $visits));
        self::assertNull($visits[0][0]->visitId);
        self::assertNotNull($visits[1][0]->visitId);
        self::assertNotNull($visits[0][0]->bookingId);
        self::assertSame(3, $this->rowCount('appointment', "bookingId = '{$visits[0][0]->bookingId}'"));
    }

    public function testASingleServiceKeepsNoLink(): void
    {
        $visits = $this->appointments->book(self::booking([[self::MONDAY_8, ['svc']]]), self::earlySunday())['visits'];

        self::assertNull($visits[0][0]->visitId);
        self::assertNull($visits[0][0]->bookingId);
    }

    public function testRecordsNothingWhenOneDateIsTaken(): void
    {
        $this->appointment('taken', '2026-08-10 06:00:00', '2026-08-10 07:00:00');

        // La date prise est la première dans le temps, mais la seconde reçue.
        $this->expectReservationError('SLOT_UNAVAILABLE', fn () => $this->appointments->book(self::booking([['2026-08-17T06:00:00.000Z', ['svc']], [self::MONDAY_8, ['svc']]]), self::earlySunday()), 1);

        self::assertSame(0, $this->rowCount('appointment', "id <> 'taken'"));
        self::assertSame(0, $this->rowCount('customer'));
        self::assertSame(0, $this->rowCount('appointment_activity'));
        self::assertSame(0, $this->rowCount('audit_event'));
    }

    public function testRefusesTwoDatesThatOverlap(): void
    {
        $this->expectReservationError('SLOT_UNAVAILABLE', fn () => $this->appointments->book(self::booking([[self::MONDAY_8, ['svc']], ['2026-08-10T06:15:00.000Z', ['svc']]]), self::earlySunday()), 1);

        self::assertSame(0, $this->rowCount('appointment'));
    }

    public function testAcceptsTwoVisitsOnTheSameDay(): void
    {
        $visits = $this->appointments->book(self::booking([[self::MONDAY_8, ['svc']], ['2026-08-10T12:00:00.000Z', ['svc']]]), self::earlySunday())['visits'];

        self::assertSame([[self::MONDAY_8], ['2026-08-10T12:00:00.000Z']], array_map(self::hours(...), $visits));
    }

    public function testRefusesAVisitAcrossTheMiddayBreak(): void
    {
        $this->browService();

        // 10 h – 11 h 40, alors que la matinée finit à 11 h 30.
        $this->expectReservationError('SLOT_UNAVAILABLE', fn () => $this->appointments->book(self::booking([['2026-08-10T08:00:00.000Z', ['svc', 'sourcils']]]), self::earlySunday()), 0);

        self::assertSame(0, $this->rowCount('appointment'));
    }

    public function testAVoucherLimitsOnlyItsVisit(): void
    {
        $this->browService();
        $this->pdo->exec("UPDATE service SET realdealsValidUntil = '2026-08-10' WHERE id = 'svc'");
        $late = '2026-08-17T06:00:00.000Z';

        $this->expectReservationError('REALDEALS_UNAVAILABLE', fn () => $this->appointments->book(self::booking([['2026-08-10T07:00:00.000Z', ['sourcils']], [$late, ['sourcils', 'svc']]], ['svc']), self::earlySunday()), 1);
        self::assertSame(0, $this->rowCount('appointment'));

        $input = self::booking([[self::MONDAY_8, ['svc', 'sourcils']]], ['svc']);
        $input['visits'][] = self::booking([[$late, ['svc']]])['visits'][0];
        $visits = $this->appointments->book($input, self::earlySunday())['visits'];

        self::assertSame([[true, false], [false]], array_map(static fn (array $visit): array => array_column($visit, 'hasRealdeals'), $visits));
        self::assertSame([['2026-08-10', null], [null]], array_map(static fn (array $visit): array => array_column($visit, 'realdealsValidUntil'), $visits));
    }

    public function testNamesTheVoucherOnlyWhenItsServiceIsTheOneMissing(): void
    {
        $this->browService();
        $this->pdo->exec("UPDATE service SET realdealsValidUntil = '2026-08-10' WHERE id = 'svc'");
        $this->pdo->exec("UPDATE service SET isBookable = 0 WHERE id = 'sourcils'");

        $this->expectReservationError('SLOT_UNAVAILABLE', fn () => $this->appointments->book(self::booking([[self::MONDAY_8, ['svc', 'sourcils']]], ['svc']), self::earlySunday()), 0);
    }

    /**
     * Des soins de 30 minutes à la suite, réservés en une fois.
     *
     * @param non-empty-list<string> $startsAt une visite par heure
     * @return array{visits: non-empty-list<non-empty-list<Appointment>>, customer: Customer}
     */
    private function bookHalfHours(int $services, array $startsAt = [self::MONDAY_8]): array
    {
        $ids = ['svc'];
        for ($number = 2; $number <= $services; $number++) {
            $ids[] = $this->service("svc{$number}", ['categoryId' => 'cat', 'durationMinutes' => 30]);
        }

        return $this->appointments->book(self::booking(array_map(static fn (string $start): array => [$start, $ids], $startsAt)), self::earlySunday());
    }

    private function reload(Appointment $appointment): Appointment
    {
        return Appointment::find($this->pdo, $appointment->id) ?? throw new \LogicException('Rendez-vous introuvable.');
    }

    public function testMovesAVisitByAQuarterHourBothWays(): void
    {
        ['visits' => [$visit], 'customer' => $customer] = $this->bookHalfHours(2);

        // Depuis n'importe lequel de ses soins, l'heure est celle de l'arrivée.
        $later = $this->appointments->move($visit[1]->id, $customer->id, self::at('2026-08-10T06:15:00.000Z'), self::earlySunday());
        self::assertSame(['2026-08-10T06:15:00.000Z', '2026-08-10T06:45:00.000Z'], self::hours($later));
        self::assertSame([$visit[0]->visitId, $visit[0]->visitId], array_column($later, 'visitId'));
        self::assertEquals([$visit[0]->startsAt, $visit[1]->startsAt], array_column($later, 'previousStartsAt'));

        $back = $this->appointments->move($visit[0]->id, $customer->id, self::at(self::MONDAY_8), self::earlySunday());
        self::assertSame([self::MONDAY_8, '2026-08-10T06:30:00.000Z'], self::hours($back));
        self::assertSame(4, $this->rowCount('appointment_activity', "type = 'RESCHEDULED'"));
        self::assertSame(4, $this->rowCount('audit_event', "action = 'RESCHEDULED'"));
    }

    public function testTightensAVisitWithoutChangingItsStart(): void
    {
        ['visits' => [$visit], 'customer' => $customer] = $this->bookHalfHours(3);
        $this->appointments->cancel($visit[1]->id, $customer->id, self::earlySunday());

        $moved = $this->appointments->move($visit[0]->id, $customer->id, self::at(self::MONDAY_8), self::earlySunday());

        self::assertSame([$visit[0]->id, $visit[2]->id], array_column($moved, 'id'));
        self::assertSame([self::MONDAY_8, '2026-08-10T06:30:00.000Z'], self::hours($moved));
        self::assertNull($this->reload($visit[1])->visitId);
    }

    public function testMovesAServiceLaterWhileTheOtherComesEarlier(): void
    {
        ['visits' => [$visit], 'customer' => $customer] = $this->bookHalfHours(3);
        $this->appointments->cancel($visit[1]->id, $customer->id, self::earlySunday());

        $moved = $this->appointments->move($visit[2]->id, $customer->id, self::at('2026-08-10T06:15:00.000Z'), self::earlySunday());

        self::assertSame(['2026-08-10T06:15:00.000Z', '2026-08-10T06:45:00.000Z'], self::hours($moved));
    }

    public function testMovingOneDateLeavesTheOthersAlone(): void
    {
        ['visits' => $visits, 'customer' => $customer] = $this->bookHalfHours(2, [self::MONDAY_8, '2026-08-17T06:00:00.000Z']);

        $this->appointments->move($visits[0][0]->id, $customer->id, self::at('2026-08-10T12:00:00.000Z'), self::earlySunday());

        self::assertSame(['2026-08-17T06:00:00.000Z', '2026-08-17T06:30:00.000Z'], self::hours(array_map($this->reload(...), $visits[1])));
    }

    public function testMovesAVisitWithItsRecordedDurationsWhileEveryServiceIsBookable(): void
    {
        ['visits' => [$visit], 'customer' => $customer] = $this->bookHalfHours(2);
        $move = fn (): array => $this->appointments->move($visit[0]->id, $customer->id, self::at('2026-08-10T12:00:00.000Z'), self::earlySunday());

        $this->pdo->exec("UPDATE service SET isBookable = 0 WHERE id = 'svc2'");
        $this->expectReservationError('SLOT_UNAVAILABLE', $move);

        $this->pdo->exec("UPDATE service SET isBookable = 1, durationMinutes = 300 WHERE id = 'svc2'");
        self::assertSame(['2026-08-10T12:00:00.000Z', '2026-08-10T12:30:00.000Z'], self::hours($move()));
    }

    public function testAVoucherLimitsTheDatesOfItsWholeVisit(): void
    {
        $this->browService();
        $this->pdo->exec("UPDATE service SET realdealsValidUntil = '2026-08-10' WHERE id = 'svc'");
        ['visits' => [$visit], 'customer' => $customer] = $this->appointments->book(self::booking([[self::MONDAY_8, ['svc', 'sourcils']]], ['svc']), self::earlySunday());

        $this->expectReservationError('SLOT_UNAVAILABLE', fn () => $this->appointments->move($visit[0]->id, $customer->id, self::at('2026-08-17T06:00:00.000Z'), self::earlySunday()));
        self::assertCount(2, $this->appointments->move($visit[0]->id, $customer->id, self::at('2026-08-10T12:00:00.000Z'), self::earlySunday()));
    }

    public function testCancelsOneServiceOrTheWholeVisit(): void
    {
        ['visits' => [$visit], 'customer' => $customer] = $this->bookHalfHours(3);

        $one = $this->appointments->cancel($visit[1]->id, $customer->id, self::earlySunday());
        self::assertSame([$visit[1]->id], array_column($one['cancelled'], 'id'));
        self::assertSame([$visit[0]->id, $visit[2]->id], array_column($one['kept'], 'id'));
        self::assertSame([self::MONDAY_8, '2026-08-10T07:00:00.000Z'], self::hours($one['kept']));

        $rest = $this->appointments->cancel($visit[2]->id, $customer->id, self::earlySunday()->modify('+20 minutes'), wholeVisit: true);
        self::assertSame([$visit[0]->id, $visit[2]->id], array_column($rest['cancelled'], 'id'));
        self::assertSame(['CANCELLED', 'CANCELLED'], array_column($rest['cancelled'], 'status'));
        self::assertSame([], $rest['kept']);
        self::assertSame(2, $this->rowCount('appointment', "cancelledAt = '2026-08-09 00:20:00.000'"));
        self::assertSame(3, $this->rowCount('appointment_activity', "type = 'CANCELLED'"));
        self::assertSame(3, $this->rowCount('audit_event', "action = 'CANCELLED'"));
    }

    public function testTheDeadlineFollowsTheFirstService(): void
    {
        ['visits' => [$visit], 'customer' => $customer] = $this->bookHalfHours(3);
        // Vendredi, la limite du lundi : passée pour le premier soin, pas pour le dernier.
        $this->pdo->exec("UPDATE appointment SET createdAt = '2026-08-01 08:00:00'");
        $now = self::at('2026-08-07T06:30:00.000Z');

        $this->expectReservationError('APPOINTMENT_UNAVAILABLE', fn () => $this->appointments->move($visit[2]->id, $customer->id, self::at('2026-08-17T06:00:00.000Z'), $now));
        $this->expectReservationError('APPOINTMENT_UNAVAILABLE', fn () => $this->appointments->cancel($visit[2]->id, $customer->id, $now));
        self::assertSame(3, $this->rowCount('appointment', "status = 'CONFIRMED'"));

        // Le premier annulé, le délai repart du suivant encore confirmé.
        $this->pdo->exec("UPDATE appointment SET status = 'CANCELLED' WHERE id IN ('{$visit[0]->id}', '{$visit[1]->id}')");
        self::assertCount(1, $this->appointments->cancel($visit[2]->id, $customer->id, $now)['cancelled']);
    }

    public function testCannotTouchAVisitThatHasStarted(): void
    {
        ['visits' => [$visit], 'customer' => $customer] = $this->bookHalfHours(2);
        $now = self::at('2026-08-10T06:10:00.000Z');

        $this->expectReservationError('APPOINTMENT_UNAVAILABLE', fn () => $this->appointments->move($visit[1]->id, $customer->id, self::at('2026-08-17T06:00:00.000Z'), $now));
        $this->expectReservationError('APPOINTMENT_UNAVAILABLE', fn () => $this->appointments->cancel($visit[1]->id, $customer->id, $now, wholeVisit: true));
    }

    public function testLeavesAServiceReassignedToSomeoneElseAlone(): void
    {
        ['visits' => [$visit], 'customer' => $customer] = $this->bookHalfHours(3);
        $this->customer('other');
        $this->pdo->exec("UPDATE appointment SET customerId = 'other' WHERE id = '{$visit[2]->id}'");

        $moved = $this->appointments->move($visit[0]->id, $customer->id, self::at('2026-08-10T12:00:00.000Z'), self::earlySunday());
        self::assertSame([$visit[0]->id, $visit[1]->id], array_column($moved, 'id'));

        $result = $this->appointments->cancel($visit[0]->id, $customer->id, self::earlySunday());
        self::assertSame([$visit[1]->id], array_column($result['kept'], 'id'));
        self::assertCount(1, $this->appointments->cancel($visit[1]->id, $customer->id, self::earlySunday(), wholeVisit: true)['cancelled']);

        $other = $this->reload($visit[2]);
        self::assertSame(['CONFIRMED', '2026-08-10T07:00:00.000Z'], [$other->status, LocalTime::toIso($other->startsAt)]);
    }

    /** Raccourci au catalogue, le soin déjà pris garde sa durée : il doit finir avant la fermeture. */
    public function testMovesASingleServiceWithItsRecordedDuration(): void
    {
        $this->pdo->exec("UPDATE service SET durationMinutes = 60 WHERE id = 'svc'");
        $created = $this->appointments->create(self::input(), self::earlySunday());
        $this->pdo->exec("UPDATE service SET durationMinutes = 30 WHERE id = 'svc'");
        $move = fn (string $startsAt): array => $this->appointments->move($created['appointment']->id, $created['customer']->id, self::at($startsAt), self::earlySunday());

        // Fermeture à 18:30, heure suisse.
        $this->expectReservationError('SLOT_UNAVAILABLE', fn () => $move('2026-08-10T16:00:00.000Z'));
        self::assertSame('2026-08-10T16:30:00.000Z', LocalTime::toIso($move('2026-08-10T15:30:00.000Z')[0]->endsAt));
    }

    /** Pris le dimanche pour le lundi : la limite est déjà passée, une erreur doit pouvoir se corriger. */
    public function testLeavesHalfAnHourToUndoALateBooking(): void
    {
        $created = $this->appointments->create(self::input(), self::earlySunday());
        $cancel = fn (string $now): array => $this->appointments->cancel($created['appointment']->id, $created['customer']->id, self::at($now));

        $this->expectReservationError('APPOINTMENT_UNAVAILABLE', fn () => $cancel('2026-08-09T00:30:00.000Z'));
        self::assertCount(1, $cancel('2026-08-09T00:29:59.000Z')['cancelled']);
    }

    public function testNeverUndoesAnAppointmentThatHasStarted(): void
    {
        $this->appointment('imminent', '2026-08-10 06:00:00', '2026-08-10 07:00:00', ['customerId' => $this->customer(), 'createdAt' => '2026-08-10 05:45:00']);

        $this->expectReservationError('APPOINTMENT_UNAVAILABLE', fn () => $this->appointments->cancel('imminent', 'cus', self::at('2026-08-10T06:00:00.000Z')));
        self::assertCount(1, $this->appointments->cancel('imminent', 'cus', self::at('2026-08-10T05:59:00.000Z'))['cancelled']);
    }
}
