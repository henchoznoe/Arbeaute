<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Reservation;

use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Reservation\Appointments;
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

    private function expectReservationError(string $reason, callable $work): void
    {
        try {
            $work();
            self::fail("{$reason} attendu.");
        } catch (ReservationException $exception) {
            self::assertSame($reason, $exception->reason);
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

        $moved = $this->appointments->move($created['appointment']->id, $created['customer']->id, self::at('2026-08-10T12:00:00.000Z'), self::earlySunday());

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

    public function testRecordsACustomerCancellationUntil24HoursBefore(): void
    {
        $created = $this->appointments->create(self::input(), self::earlySunday());

        $this->expectReservationError('APPOINTMENT_UNAVAILABLE', fn () => $this->appointments->cancel($created['appointment']->id, $created['customer']->id, self::at('2026-08-09T06:00:00.000Z')));

        $cancelled = $this->appointments->cancel($created['appointment']->id, $created['customer']->id, self::at('2026-08-09T05:59:59.000Z'));
        self::assertSame('CANCELLED', $cancelled->status);
        self::assertSame(1, $this->rowCount('appointment_activity', "type = 'CANCELLED'"));
        // L'heure redevient libre.
        $this->appointments->create(['email' => 'autre@example.ch'] + self::input(), self::earlySunday());
    }
}
