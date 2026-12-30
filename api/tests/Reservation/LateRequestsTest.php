<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Reservation;

use Arbeaute\Notifications\Notifier;
use Arbeaute\Reservation\Appointments;
use Arbeaute\Reservation\LateRequest;
use Arbeaute\Reservation\LateRequestException;
use Arbeaute\Reservation\LateRequests;
use Arbeaute\Reservation\LocalTime;
use Arbeaute\Tests\Database\DatabaseTestCase;
use Arbeaute\Tests\Support\RecordingNotifier;
use DateTimeImmutable;
use RuntimeException;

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

    public function testCreatesTheAppointmentOnAcceptance(): void
    {
        $request = $this->requests->create(self::input(), self::mondayMorning())['request'];

        $accepted = $this->requests->accept($request->id, self::mondayMorning());

        self::assertSame('ACCEPTED', $accepted['request']->status);
        self::assertSame($accepted['appointment']->id, $accepted['request']->appointmentId);
        self::assertSame(self::REQUESTED, LocalTime::toIso($accepted['appointment']->startsAt));
        self::assertSame(1, $this->rowCount('appointment', "startsAt = '2026-08-10 08:00:00.000' AND endsAt = '2026-08-10 08:30:00.000'"));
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
        self::assertFalse($request->isExpired(self::at('2026-08-10T07:29:59.000Z')));
        self::assertTrue($request->isExpired(self::at('2026-08-10T07:30:00.000Z')));
        self::assertSame(1, $this->requests->pendingCount(self::mondayMorning()));
        self::assertSame(0, $this->requests->pendingCount(self::at('2026-08-10T07:30:00.000Z')));

        $declined = $this->requests->decline($request->id, null, self::mondayMorning());
        self::assertFalse($declined->isExpired(self::at('2027-01-01T00:00:00Z')));
    }

    public function testClosesAnUnansweredRequestHalfAnHourBeforeAndSaysSoOnce(): void
    {
        $request = $this->requests->create(self::input(), self::mondayMorning())['request'];
        $notifier = new RecordingNotifier();

        self::assertSame(0, $this->requests->expireDue(self::at('2026-08-10T07:29:59.000Z'), $notifier));
        // La limite vaut même si la tâche n'est pas encore passée.
        $this->expectLateError('EXPIRED', fn () => $this->requests->accept($request->id, self::at('2026-08-10T07:30:00.000Z')));
        self::assertSame(1, $this->requests->expireDue(self::at('2026-08-10T07:30:00.000Z'), $notifier));
        self::assertSame(0, $this->requests->expireDue(self::at('2026-08-10T07:35:00.000Z'), $notifier));

        self::assertSame(['late-request-expired:lea@example.ch'], $notifier->sent);
        self::assertSame('EXPIRED', LateRequest::find($this->pdo, $request->id)?->status);
        $this->expectLateError('ALREADY_DECIDED', fn () => $this->requests->accept($request->id, self::at('2026-08-10T07:35:00.000Z')));
        self::assertSame(0, $this->rowCount('appointment'));
    }

    public function testARequestSentWithinTheLastHalfHourWaitsUntilItsHour(): void
    {
        $this->settings(['lateRequestsEnabled' => 1, 'lateRequestFloorHours' => 0]);
        $request = $this->requests->create(self::input(), self::at('2026-08-10T07:40:00.000Z'))['request'];
        $notifier = new RecordingNotifier();

        self::assertSame(0, $this->requests->expireDue(self::at('2026-08-10T07:59:00.000Z'), $notifier));
        self::assertSame(1, $this->requests->pendingCount(self::at('2026-08-10T07:59:00.000Z')));
        self::assertSame(1, $this->requests->expireDue(self::at(self::REQUESTED), $notifier));
        self::assertSame('EXPIRED', LateRequest::find($this->pdo, $request->id)?->status);
    }

    public function testAnsweredRequestsAndErasedPeopleReceiveNothing(): void
    {
        $answered = $this->requests->create(self::input(), self::mondayMorning())['request'];
        $this->requests->decline($answered->id, null, self::mondayMorning());
        $erased = $this->requests->create(self::input('2026-08-10T08:15:00.000Z'), self::mondayMorning());
        $this->pdo->exec("UPDATE customer SET anonymizedAt = '2026-08-10 06:30:00'");
        $notifier = new RecordingNotifier();

        self::assertSame(1, $this->requests->expireDue(self::at(self::REQUESTED), $notifier));
        self::assertSame([], $notifier->sent);
        self::assertSame('EXPIRED', LateRequest::find($this->pdo, $erased['request']->id)?->status);
    }

    /** Le message et la clôture vont ensemble : sans l'un, l'autre se retente. */
    public function testKeepsTheRequestOpenWhenTheMessageCannotBeQueued(): void
    {
        $request = $this->requests->create(self::input(), self::mondayMorning())['request'];
        $broken = $this->createStub(Notifier::class);
        $broken->method('lateRequestExpired')->willThrowException(new RuntimeException('file indisponible'));

        try {
            $this->requests->expireDue(self::at(self::REQUESTED), $broken);
            self::fail('Exception attendue.');
        } catch (RuntimeException) {
            self::assertSame('PENDING', LateRequest::find($this->pdo, $request->id)?->status);
        }
    }

    public function testTheMigrationClosesOldRequestsOnly(): void
    {
        $this->customer();
        foreach (['ancienne' => '2020-01-01 08:00:00', 'future' => '2099-01-01 08:00:00'] as $id => $startsAt) {
            $this->insert('appointment_request', ['id' => $id, 'serviceId' => 'svc', 'customerId' => 'cus', 'requestedStartsAt' => $startsAt, 'serviceNameSnapshot' => 'Soin', 'servicePriceCents' => 9000, 'serviceDurationMinutes' => 30]);
        }
        $migration = (string) file_get_contents(dirname(__DIR__, 2) . '/migrations/0013_unanswered_requests.sql');
        self::assertSame(1, preg_match_all('/^UPDATE .*?;/ms', $migration, $updates));
        foreach ($updates[0] as $update) {
            $this->pdo->exec($update);
        }

        self::assertSame(['EXPIRED', 'PENDING'], [LateRequest::find($this->pdo, 'ancienne')?->status, LateRequest::find($this->pdo, 'future')?->status]);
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
