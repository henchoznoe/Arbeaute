<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Reservation\Availability;

use Arbeaute\Reservation\Availability\Availability;
use Arbeaute\Reservation\Availability\BookedAppointment;
use Arbeaute\Reservation\Availability\DayAvailability;
use Arbeaute\Reservation\Availability\DayState;
use Arbeaute\Reservation\Availability\ExceptionPeriod;
use Arbeaute\Reservation\Availability\ServiceTimings;
use Arbeaute\Reservation\Availability\Slot;
use Arbeaute\Reservation\Availability\WeeklyRange;
use Arbeaute\Reservation\Availability\WindowRequest;
use Arbeaute\Reservation\BookingSettings;
use Arbeaute\Reservation\LocalTime;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Port de `tests/reservation/availability.test.ts`. Les cas, les dates et les
 * attentes sont repris tels quels : c'est la spécification du moteur.
 */
final class AvailabilityTest extends TestCase
{
    private const string MONDAY = '2026-08-10';

    private static function at(string $iso): DateTimeImmutable
    {
        return new DateTimeImmutable($iso);
    }

    private static function earlySunday(): DateTimeImmutable
    {
        return self::at('2026-08-09T00:00:00.000Z');
    }

    private static function day(string $dateKey): WindowRequest
    {
        return new WindowRequest('service', $dateKey, $dateKey);
    }

    private static function range(string $from, string $to, bool $withRealdeals = false, ?string $exclude = null): WindowRequest
    {
        return new WindowRequest('service', $from, $to, $exclude === null ? [] : [$exclude], withRealdeals: $withRealdeals);
    }

    /**
     * @param list<Slot> $slots
     * @return list<string>
     */
    private static function labels(array $slots): array
    {
        return array_map(static fn (Slot $slot): string => $slot->label, $slots);
    }

    /** @param list<Slot> $slots */
    private static function hasLabel(array $slots, string $label): bool
    {
        return in_array($label, self::labels($slots), true);
    }

    private static function appointment(string $startsAt, string $endsAt): BookedAppointment
    {
        return new BookedAppointment(self::at($startsAt), self::at($endsAt));
    }

    // public availability

    public function testKeepsOrdinarySlotsOpenAfterTheLastDayForRealdeals(): void
    {
        $loader = new FakeWindowLoader(realdealsValidUntil: self::MONDAY, weekly: [new WeeklyRange(1, 480, 660), new WeeklyRange(2, 480, 660)]);
        $availability = new Availability($loader);

        $voucher = $availability->availabilityByDate(self::range(self::MONDAY, '2026-08-11', withRealdeals: true), self::earlySunday(), BookingSettings::defaults());
        $ordinary = $availability->availabilityByDate(self::range(self::MONDAY, '2026-08-11'), self::earlySunday(), BookingSettings::defaults());

        self::assertSame(DayState::Available, $voucher[self::MONDAY]->state);
        self::assertSame([], $voucher['2026-08-11']->slots);
        self::assertSame(DayState::Available, $ordinary['2026-08-11']->state);
    }

    public function testSupportsSplitSchedulesAndQuarterHourStarts(): void
    {
        $slots = (new Availability(new FakeWindowLoader(durationMinutes: 40)))->slotsForDay(self::day(self::MONDAY), self::earlySunday(), BookingSettings::defaults());

        self::assertEquals(new Slot('2026-08-10T06:00:00.000Z', '08:00', false), $slots[0]);
        self::assertTrue(self::hasLabel($slots, '10:45'));
        self::assertFalse(self::hasLabel($slots, '11:00'));
        self::assertTrue(self::hasLabel($slots, '13:30'));
    }

    /** @return iterable<string, array{int}> */
    public static function durations(): iterable
    {
        foreach ([1, 10, 15, 40, 90, 120] as $minutes) {
            yield "{$minutes} min" => [$minutes];
        }
    }

    #[DataProvider('durations')]
    public function testKeepsAServiceInsideTheOpeningRange(int $durationMinutes): void
    {
        $slots = (new Availability(new FakeWindowLoader(durationMinutes: $durationMinutes)))->slotsForDay(self::day(self::MONDAY), self::earlySunday(), BookingSettings::defaults());

        self::assertNotEmpty($slots);
        foreach ($slots as $slot) {
            self::assertSame(0, (int) substr($slot->label, 3) % 15);
        }
    }

    public function testLeavesRoomForExistingAppointmentsOnly(): void
    {
        $loader = new FakeWindowLoader(appointments: [self::appointment('2026-08-10T06:30:00.000Z', '2026-08-10T07:00:00.000Z')]);
        $slots = (new Availability($loader))->slotsForDay(self::day(self::MONDAY), self::earlySunday(), BookingSettings::defaults());

        // De 8:30 à 9:00 : on peut finir juste avant et reprendre juste après.
        self::assertTrue(self::hasLabel($slots, '08:00'));
        self::assertFalse(self::hasLabel($slots, '08:15'));
        self::assertFalse(self::hasLabel($slots, '08:45'));
        self::assertTrue(self::hasLabel($slots, '09:00'));
    }

    public function testAppliesClosuresAndExceptionalOpenings(): void
    {
        $closed = (new Availability(new FakeWindowLoader(exceptions: [new ExceptionPeriod(false, self::at('2026-08-10T05:00:00.000Z'), self::at('2026-08-10T17:00:00.000Z'))])))
            ->slotsForDay(self::day(self::MONDAY), self::earlySunday(), BookingSettings::defaults());
        self::assertSame([], $closed);

        $sundayOpening = (new Availability(new FakeWindowLoader(weekly: [], exceptions: [new ExceptionPeriod(true, self::at('2026-08-16T08:00:00.000Z'), self::at('2026-08-16T10:00:00.000Z'))])))
            ->slotsForDay(self::day('2026-08-16'), self::earlySunday(), BookingSettings::defaults());
        self::assertSame('10:00', $sundayOpening[0]->label);
    }

    public function testEnforcesTheTwelveHourNoticeAndThreeMonthHorizon(): void
    {
        $tooSoon = (new Availability(new FakeWindowLoader()))->slotsForDay(self::day(self::MONDAY), self::at('2026-08-09T20:00:01.000Z'), BookingSettings::defaults());
        self::assertFalse(self::hasLabel($tooSoon, '08:00'));

        $tooFar = (new Availability(new FakeWindowLoader()))->slotsForDay(self::day('2026-12-07'), self::at('2026-08-06T08:00:00.000Z'), BookingSettings::defaults());
        self::assertSame([], $tooFar);
    }

    public function testAppliesTheConfiguredNoticeHorizonAndSlotInterval(): void
    {
        $settings = new BookingSettings(minBookingNoticeHours: 0, bookingHorizonMonths: 1, slotIntervalMinutes: 20);
        $slots = (new Availability(new FakeWindowLoader()))->slotsForDay(self::day(self::MONDAY), self::at('2026-08-10T05:59:00.000Z'), $settings);

        self::assertSame(['08:00', '08:20', '08:40'], array_slice(self::labels($slots), 0, 3));
    }

    // heures sur demande

    private static function mondayMorning(): DateTimeImmutable
    {
        return self::at('2026-08-10T06:00:00.000Z');
    }

    private static function lateRequests(): BookingSettings
    {
        return new BookingSettings(lateRequestsEnabled: true, lateRequestFloorHours: 2);
    }

    public function testLeavesTheDayFullWhileLateRequestsAreOff(): void
    {
        $day = (new Availability(new FakeWindowLoader()))->availabilityByDate(self::range(self::MONDAY, self::MONDAY), self::mondayMorning(), BookingSettings::defaults());

        self::assertEquals(new DayAvailability(DayState::Full), $day[self::MONDAY]);
    }

    public function testShowsTheDayOnRequestOnceTheSettingIsOn(): void
    {
        $day = (new Availability(new FakeWindowLoader()))->availabilityByDate(self::range(self::MONDAY, self::MONDAY), self::mondayMorning(), self::lateRequests());

        self::assertSame(DayState::OnRequest, $day[self::MONDAY]->state);
        self::assertNotEmpty($day[self::MONDAY]->slots);
        foreach ($day[self::MONDAY]->slots as $slot) {
            self::assertTrue($slot->onRequest);
        }
    }

    public function testOffersNothingBelowTheFloorEvenOnRequest(): void
    {
        $slots = (new Availability(new FakeWindowLoader()))->slotsForDay(self::day(self::MONDAY), self::mondayMorning(), self::lateRequests());

        // Le plancher est à 8 h + 2 h : la première heure proposée est 10 h.
        self::assertFalse(self::hasLabel($slots, '09:45'));
        self::assertSame('10:00', $slots[0]->label);
    }

    public function testKeepsTheHorizonAsAHardFilter(): void
    {
        $slots = (new Availability(new FakeWindowLoader()))->slotsForDay(self::day('2026-12-07'), self::at('2026-08-06T08:00:00.000Z'), self::lateRequests());

        self::assertSame([], $slots);
    }

    public function testSeparatesBookableAndOnRequestHoursWithinOneDay(): void
    {
        $day = (new Availability(new FakeWindowLoader()))->availabilityByDate(self::range(self::MONDAY, self::MONDAY), self::at('2026-08-09T21:00:00.000Z'), self::lateRequests());

        self::assertSame(DayState::Available, $day[self::MONDAY]->state);
        $byLabel = [];
        foreach ($day[self::MONDAY]->slots as $slot) {
            $byLabel[$slot->label] = $slot->onRequest;
        }
        self::assertTrue($byLabel['08:00']);
        self::assertFalse($byLabel['16:00']);
    }

    public function testNeverReturnsAnOnRequestHourAsTheNextSlot(): void
    {
        $found = (new Availability(new FakeWindowLoader()))->nextAvailable(self::day(self::MONDAY), self::mondayMorning(), self::lateRequests());

        self::assertSame('2026-08-17', $found?->dateKey);
        self::assertFalse($found->slot->onRequest);
    }

    // batched availability

    /** @return list<BookedAppointment> */
    private static function batchAppointments(): array
    {
        return [self::appointment('2026-08-10T06:30:00.000Z', '2026-08-10T07:00:00.000Z')];
    }

    /** @return list<ExceptionPeriod> */
    private static function batchExceptions(): array
    {
        return [new ExceptionPeriod(true, self::at('2026-08-16T08:00:00.000Z'), self::at('2026-08-16T10:00:00.000Z'))];
    }

    public function testMatchesTheDayByDayComputationOverAWholeWeek(): void
    {
        $byDate = (new Availability(new FakeWindowLoader(durationMinutes: 40, exceptions: self::batchExceptions(), appointments: self::batchAppointments())))
            ->slotsByDate(self::range(self::MONDAY, '2026-08-16'), self::earlySunday(), BookingSettings::defaults());

        foreach (LocalTime::dateKeysInRange(self::MONDAY, '2026-08-16') as $dateKey) {
            $single = (new Availability(new FakeWindowLoader(durationMinutes: 40, exceptions: self::batchExceptions(), appointments: self::batchAppointments())))
                ->slotsForDay(self::day($dateKey), self::earlySunday(), BookingSettings::defaults());
            self::assertEquals($single, $byDate[$dateKey], $dateKey);
        }
    }

    public function testLoadsTheDatabaseOnceForTheWholeRange(): void
    {
        $loader = new FakeWindowLoader();
        (new Availability($loader))->slotsByDate(self::range(self::MONDAY, '2026-08-16'), self::earlySunday(), BookingSettings::defaults());
        (new Availability($loader))->availabilityByDate(self::range(self::MONDAY, '2026-08-16'), self::earlySunday(), BookingSettings::defaults());

        self::assertCount(2, $loader->requests);
    }

    public function testDistinguishesAvailableFullAndClosedDaysInOneRange(): void
    {
        $loader = new FakeWindowLoader(
            weekly: [new WeeklyRange(1, 480, 540), new WeeklyRange(2, 480, 540), new WeeklyRange(3, 480, 540)],
            exceptions: [new ExceptionPeriod(false, self::at('2026-08-12T05:00:00.000Z'), self::at('2026-08-12T18:00:00.000Z'))],
            appointments: [self::appointment('2026-08-11T06:00:00.000Z', '2026-08-11T07:00:00.000Z')],
        );
        $availability = (new Availability($loader))->availabilityByDate(self::range(self::MONDAY, '2026-08-13'), self::earlySunday(), BookingSettings::defaults());

        self::assertSame(DayState::Available, $availability[self::MONDAY]->state);
        self::assertEquals(new DayAvailability(DayState::Full), $availability['2026-08-11']);
        self::assertEquals(DayAvailability::closed(), $availability['2026-08-12']);
        self::assertEquals(DayAvailability::closed(), $availability['2026-08-13']);
    }

    public function testFindsTheNextOpenDayWithoutQueryingPerDay(): void
    {
        $loader = new FakeWindowLoader();
        $found = (new Availability($loader))->nextAvailable(self::day('2026-08-11'), self::earlySunday(), BookingSettings::defaults());

        self::assertSame('2026-08-17', $found?->dateKey);
        self::assertSame('08:00', $found->slot->label);
        self::assertCount(1, $loader->requests);
    }

    public function testExcludesTheMovedAppointmentWhileScanningTheNextSlot(): void
    {
        $loader = new FakeWindowLoader();
        (new Availability($loader))->nextAvailable(self::range('2026-08-11', '2026-08-11', exclude: 'current-appointment'), self::earlySunday(), BookingSettings::defaults());

        self::assertSame(['current-appointment'], $loader->requests[0]->excludeAppointmentIds);
    }

    public function testReturnsNothingWhenTheServiceIsNotBookable(): void
    {
        $availability = new Availability(new FakeWindowLoader(bookable: false));

        self::assertSame([], $availability->slotsByDate(self::range(self::MONDAY, '2026-08-16'), self::earlySunday(), BookingSettings::defaults()));
        self::assertNull($availability->nextAvailable(self::day(self::MONDAY), self::earlySunday(), BookingSettings::defaults()));
    }

    // ajouts propres au port PHP

    public function testSerializesSlotsLikeTheNextJsApi(): void
    {
        $slots = (new Availability(new FakeWindowLoader()))->slotsForDay(self::day(self::MONDAY), self::earlySunday(), BookingSettings::defaults());

        self::assertSame('{"startsAt":"2026-08-10T06:00:00.000Z","label":"08:00","state":"OPEN"}', json_encode($slots[0]));
    }

    public function testAdminReschedulingKeepsRecordedTimingsAndIgnoresTheNotice(): void
    {
        $loader = new FakeWindowLoader(durationMinutes: 120);
        $slots = (new Availability($loader))->adminAvailabilityByDate(['appt'], 'service', new ServiceTimings(30), self::MONDAY, self::MONDAY, self::at('2026-08-10T05:59:00.000Z'))[self::MONDAY]->slots;

        self::assertSame('08:00', $slots[0]->label);
        self::assertTrue(self::hasLabel($slots, '11:00'));
        self::assertSame(['appt'], $loader->requests[0]->excludeAppointmentIds);
        foreach ($slots as $slot) {
            self::assertFalse($slot->onRequest);
        }
    }

    public function testRepeatsNoSlotOnTheAutumnDaylightSavingChange(): void
    {
        $loader = new FakeWindowLoader(weekly: [new WeeklyRange(0, 0, 24 * 60)]);
        $slots = (new Availability($loader))->adminAvailabilityByDate(['appt'], 'service', new ServiceTimings(15), '2026-10-25', '2026-10-25', self::at('2026-10-01T00:00:00.000Z'))['2026-10-25']->slots;
        $starts = array_map(static fn (Slot $slot): string => $slot->startsAt, $slots);

        self::assertSame(array_values(array_unique($starts)), $starts);
    }

    /** Avant ou après un rendez-vous, sans trou plus court que le pas de la grille. */
    public function testSuggestsTheHoursThatTouchAnotherAppointment(): void
    {
        // 10:00–10:40, heure suisse ; un soin de 30 minutes.
        $loader = new FakeWindowLoader(durationMinutes: 30, appointments: [self::appointment('2026-08-10T08:00:00.000Z', '2026-08-10T08:40:00.000Z')]);
        $slots = (new Availability($loader))->slotsForDay(self::day(self::MONDAY), self::earlySunday(), BookingSettings::defaults());

        // 10:45 laisse cinq minutes, mais aucune heure de la grille ne fait mieux.
        self::assertSame(['09:30', '10:45'], self::labels(array_values(array_filter($slots, static fn (Slot $slot): bool => $slot->suggested))));
        $json = json_encode($slots[0], JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('suggested', $json);
    }
}
