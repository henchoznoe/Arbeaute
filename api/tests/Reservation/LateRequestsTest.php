<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Reservation;

use Arbeaute\Reservation\Appointments;
use Arbeaute\Reservation\LateRequest;
use Arbeaute\Reservation\LateRequestException;
use Arbeaute\Reservation\LateRequests;
use Arbeaute\Reservation\LocalTime;
use Arbeaute\Tests\Database\DatabaseTestCase;
use DateTimeImmutable;

/** Port de `tests/reservation/late-requests.test.ts`, contre MariaDB. */
final class LateRequestsTest extends DatabaseTestCase
{
    /** Lundi 10 h ; il est 8 h, l'heure n'est réservable que sur demande. */
    private const string REQUESTED = '2026-08-10T08:00:00.000Z';

    private LateRequests $requests;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bookableInstitute();
        $this->settings(['lateRequestsEnabled' => 1]);
        $this->requests = new LateRequests($this->pdo);
    }

    private static function at(string $iso): DateTimeImmutable
    {
        return new DateTimeImmutable($iso);
    }

    private static function mondayMorning(): DateTimeImmutable
    {
        return self::at('2026-08-10T06:00:00.000Z');
    }

    /** @return array{serviceId: string, requestedStartsAt: DateTimeImmutable, hasRealdeals: bool, firstName: ?string, lastName: string, email: string, phone: string, comment: ?string} */
    private static function input(string $startsAt = self::REQUESTED, string $email = 'lea@example.ch'): array
    {
        return ['serviceId' => 'svc', 'requestedStartsAt' => self::at($startsAt), 'hasRealdeals' => false, 'firstName' => 'Léa', 'lastName' => 'Müller', 'email' => $email, 'phone' => '079 123 45 67', 'comment' => 'Si possible'];
    }

    private function expectLateError(string $reason, callable $work): void
    {
        try {
            $work();
            self::fail("{$reason} attendu.");
        } catch (LateRequestException $exception) {
            self::assertSame($reason, $exception->reason);
        }
    }

    public function testRecordsTheRequestAndItsHistory(): void
    {
        $result = $this->requests->create(self::input(), self::mondayMorning());

        self::assertSame('PENDING', $result['request']->status);
        self::assertSame('Visage', $result['request']->categoryName);
        self::assertSame(0, $this->rowCount('appointment'));
        self::assertSame(1, $this->rowCount('audit_event', "entityType = 'APPOINTMENT_REQUEST' AND action = 'CREATED'"));
    }

    public function testRefusesAnHourThatBooksNormallyOrIsNotOfferedAtAll(): void
    {
        $this->expectLateError('SLOT_NOT_ON_REQUEST', fn () => $this->requests->create(self::input('2026-08-10T14:00:00.000Z'), self::at('2026-08-09T00:00:00.000Z')));
        // Sous le plancher de deux heures : plus rien n'est proposé.
        $this->expectLateError('SLOT_NOT_ON_REQUEST', fn () => $this->requests->create(self::input('2026-08-10T07:00:00.000Z'), self::mondayMorning()));
    }

    public function testRefusesEveryRequestWhenTheSettingIsOff(): void
    {
        $this->settings(['lateRequestsEnabled' => 0]);

        $this->expectLateError('REQUESTS_DISABLED', fn () => $this->requests->create(self::input(), self::mondayMorning()));
    }

    public function testCapsThePendingRequestsOfOnePerson(): void
    {
        $this->requests->create(self::input(), self::mondayMorning());
        $this->requests->create(self::input('2026-08-10T08:15:00.000Z'), self::mondayMorning());

        $this->expectLateError('TOO_MANY_PENDING', fn () => $this->requests->create(self::input('2026-08-10T08:30:00.000Z'), self::mondayMorning()));
        self::assertSame(2, $this->rowCount('appointment_request'));
    }

    public function testCreatesTheAppointmentOnAcceptanceWithItsOccupiedBounds(): void
    {
        $this->pdo->exec("UPDATE service SET preparationMinutes = 10, cleanupMinutes = 5 WHERE id = 'svc'");
        $request = $this->requests->create(self::input(), self::mondayMorning())['request'];

        $accepted = $this->requests->accept($request->id, self::mondayMorning());

        self::assertSame('ACCEPTED', $accepted['request']->status);
        self::assertSame($accepted['appointment']->id, $accepted['request']->appointmentId);
        self::assertSame(self::REQUESTED, LocalTime::toIso($accepted['appointment']->startsAt));
        self::assertSame(1, $this->rowCount('appointment', "occupiedStartsAt = '2026-08-10 07:50:00.000' AND occupiedEndsAt = '2026-08-10 08:35:00.000'"));
    }

    public function testKeepsTheRecordedVoucherOnAcceptanceEvenIfTheOfferWasDisabled(): void
    {
        $this->pdo->exec("UPDATE service SET realdealsValidUntil = '2026-08-31' WHERE id = 'svc'");
        $request = $this->requests->create(['hasRealdeals' => true] + self::input(), self::mondayMorning())['request'];
        $this->pdo->exec("UPDATE service SET realdealsValidUntil = NULL WHERE id = 'svc'");

        $appointment = $this->requests->accept($request->id, self::mondayMorning())['appointment'];

        self::assertTrue($appointment->hasRealdeals);
        self::assertSame('2026-08-31', $appointment->realdealsValidUntil);
    }

    public function testDoesNotAcceptTheSameRequestTwice(): void
    {
        $request = $this->requests->create(self::input(), self::mondayMorning())['request'];
        $this->requests->accept($request->id, self::mondayMorning());

        $this->expectLateError('ALREADY_DECIDED', fn () => $this->requests->accept($request->id, self::mondayMorning()));
        self::assertSame(1, $this->rowCount('appointment'));
    }

    public function testTranslatesAnHourTakenInTheMeantimeIntoAnOverlap(): void
    {
        $first = $this->requests->create(self::input(), self::mondayMorning())['request'];
        $second = $this->requests->create(self::input(email: 'autre@example.ch'), self::mondayMorning())['request'];
        $this->requests->accept($first->id, self::mondayMorning());

        $this->expectLateError('OVERLAP', fn () => $this->requests->accept($second->id, self::mondayMorning()));
        self::assertSame('PENDING', LateRequest::find($this->pdo, $second->id)?->status);
    }

    public function testDeclinesWithoutCreatingAnAppointmentAndKeepsTheReason(): void
    {
        $request = $this->requests->create(self::input(), self::mondayMorning())['request'];

        $declined = $this->requests->decline($request->id, 'Déjà en soin', self::mondayMorning());

        self::assertSame(['DECLINED', 'Déjà en soin'], [$declined->status, $declined->declineReason]);
        self::assertSame(0, $this->rowCount('appointment'));
    }

    public function testOnlyTheRequesterCanWithdraw(): void
    {
        $created = $this->requests->create(self::input(), self::mondayMorning());

        $this->expectLateError('REQUEST_NOT_FOUND', fn () => $this->requests->withdraw($created['request']->id, 'someone-else', self::mondayMorning()));
        self::assertSame('WITHDRAWN', $this->requests->withdraw($created['request']->id, $created['customer']->id, self::mondayMorning())->status);
        self::assertSame(1, $this->rowCount('audit_event', "entityType = 'APPOINTMENT_REQUEST' AND action = 'CANCELLED' AND actorType = 'CUSTOMER'"));
    }

    public function testExpiresLazilyAndCountsOnlyUpcomingRequests(): void
    {
        $request = $this->requests->create(self::input(), self::mondayMorning())['request'];

        self::assertFalse($request->isExpired(self::mondayMorning()));
        self::assertTrue($request->isExpired(self::at(self::REQUESTED)));
        self::assertSame(1, $this->requests->pendingCount(self::mondayMorning()));
        self::assertSame(0, $this->requests->pendingCount(self::at(self::REQUESTED)));

        $declined = $this->requests->decline($request->id, null, self::mondayMorning());
        self::assertFalse($declined->isExpired(self::at('2027-01-01T00:00:00Z')));
    }

    public function testAnAcceptedRequestBlocksTheHourForOrdinaryBookings(): void
    {
        $request = $this->requests->create(self::input(), self::mondayMorning())['request'];
        $this->requests->accept($request->id, self::mondayMorning());

        $this->expectException(\Arbeaute\Reservation\ReservationException::class);
        (new Appointments($this->pdo))->create([
            'serviceId' => 'svc', 'startsAt' => self::at(self::REQUESTED), 'firstName' => null, 'lastName' => 'Autre', 'email' => 'x@example.ch', 'phone' => '079 765 43 21', 'comment' => null,
        ], self::at('2026-08-09T00:00:00.000Z'));
    }

    public function testRequestsLeftWithoutAnswerDoNotCountForever(): void
    {
        $this->requests->create(self::input(), self::mondayMorning());
        $this->requests->create(self::input('2026-08-10T08:15:00.000Z'), self::mondayMorning());

        self::assertSame('PENDING', $this->requests->create(self::input('2026-08-17T08:00:00.000Z'), self::at('2026-08-17T05:00:00.000Z'))['request']->status);
    }
}
