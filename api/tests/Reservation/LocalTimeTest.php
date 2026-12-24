<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Reservation;

use Arbeaute\Reservation\LocalTime;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Port de `tests/reservation/time.test.ts`, plus les ajouts propres à PHP. */
final class LocalTimeTest extends TestCase
{
    private static function at(string $iso): DateTimeImmutable
    {
        return new DateTimeImmutable($iso);
    }

    public function testUsesTheCorrectSummerAndWinterOffsets(): void
    {
        self::assertSame('2026-08-10T06:00:00.000Z', LocalTime::toIso(LocalTime::localDateMinuteToUtc('2026-08-10', 8 * 60)));
        self::assertSame('2026-12-07T07:00:00.000Z', LocalTime::toIso(LocalTime::localDateMinuteToUtc('2026-12-07', 8 * 60)));
    }

    public function testKeepsLocalDayBoundsCorrectAcrossDaylightSavingChanges(): void
    {
        $spring = LocalTime::localDayBounds('2026-03-29');
        $autumn = LocalTime::localDayBounds('2026-10-25');

        self::assertSame(23 * 3600, $spring['end']->getTimestamp() - $spring['start']->getTimestamp());
        self::assertSame(25 * 3600, $autumn['end']->getTimestamp() - $autumn['start']->getTimestamp());
    }

    public function testValidatesCalendarDatesAndWeekdaysWithoutServerTimezoneLeakage(): void
    {
        $previous = date_default_timezone_get();
        date_default_timezone_set('Pacific/Kiritimati');
        try {
            self::assertFalse(LocalTime::isDateKey('2026-02-29'));
            self::assertTrue(LocalTime::isDateKey('2028-02-29'));
            self::assertSame(1, LocalTime::localDayOfWeek('2026-08-10'));
            self::assertSame('2027-01-01', LocalTime::addLocalDays('2026-12-31', 1));
            self::assertSame(
                ['2026-08-03', '2026-08-04', '2026-08-05', '2026-08-06', '2026-08-07', '2026-08-08', '2026-08-09'],
                LocalTime::localWeekDateKeys('2026-08-09'),
            );
        } finally {
            date_default_timezone_set($previous);
        }
    }

    public function testOpensTheNextWeekOnAMondayFromASunday(): void
    {
        self::assertSame('2026-08-03', LocalTime::localWeekStart('2026-08-09'));
        self::assertSame('2026-08-10', LocalTime::addLocalDays(LocalTime::localWeekStart('2026-08-09'), 7));
    }

    /** @return iterable<string, array{string, string}> rendez-vous, puis dernière limite */
    public static function changeDeadlines(): iterable
    {
        yield 'mardi, limite lundi' => ['2026-08-11T08:00:00.000Z', '2026-08-10T08:00:00.000Z'];
        yield 'vendredi, limite jeudi' => ['2026-08-14T08:00:00.000Z', '2026-08-13T08:00:00.000Z'];
        yield 'lundi, limite vendredi' => ['2026-08-10T08:00:00.000Z', '2026-08-07T08:00:00.000Z'];
        // Aucune heure du week-end ne compte : 24 heures avant samedi 0 h.
        yield 'samedi, limite vendredi 0 h' => ['2026-08-15T08:00:00.000Z', '2026-08-13T22:00:00.000Z'];
        yield 'dimanche, limite vendredi 0 h' => ['2026-08-16T08:00:00.000Z', '2026-08-13T22:00:00.000Z'];
        yield 'même heure au mur malgré le passage à l’heure d’hiver' => ['2026-10-26T09:00:00.000Z', '2026-10-23T08:00:00.000Z'];
    }

    #[DataProvider('changeDeadlines')]
    public function testCountsTwentyFourHoursWithoutTheWeekend(string $startsAt, string $deadline): void
    {
        self::assertSame($deadline, LocalTime::toIso(LocalTime::customerChangeDeadline(self::at($startsAt))));
    }

    public function testAddsWorkingDays(): void
    {
        // Du lundi 10 au dimanche 16 août 2026.
        self::assertSame(
            ['2026-08-12', '2026-08-13', '2026-08-14', '2026-08-17', '2026-08-18', '2026-08-18', '2026-08-18'],
            array_map(static fn (string $day): string => LocalTime::addWorkingDays($day, 2), LocalTime::dateKeysInRange('2026-08-10', '2026-08-16')),
        );
    }

    public function testListsEveryDateInAnInclusiveRange(): void
    {
        self::assertSame(['2026-08-20'], LocalTime::dateKeysInRange('2026-08-20', '2026-08-20'));
        self::assertSame(['2026-08-20', '2026-08-21', '2026-08-22', '2026-08-23'], LocalTime::dateKeysInRange('2026-08-20', '2026-08-23'));
        self::assertSame(['2026-08-30', '2026-08-31', '2026-09-01', '2026-09-02'], LocalTime::dateKeysInRange('2026-08-30', '2026-09-02'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function invalidRanges(): iterable
    {
        yield 'inversée' => ['2026-08-23', '2026-08-20'];
        yield 'date impossible' => ['2026-02-30', '2026-08-20'];
    }

    #[DataProvider('invalidRanges')]
    public function testRejectsAnInvertedOrInvalidRange(string $from, string $to): void
    {
        $this->expectException(InvalidArgumentException::class);
        LocalTime::dateKeysInRange($from, $to);
    }

    public function testClampsTheBookingHorizonToTheEndOfAShorterMonth(): void
    {
        $limits = LocalTime::bookingDateLimits(self::at('2026-11-30T10:00:00.000Z'), 3);

        self::assertSame('2026-11-30', $limits['min']);
        self::assertSame('2027-02-28', $limits['max']);
        self::assertSame('2027-02-28T10:00:00.000Z', LocalTime::toIso($limits['latest']));
    }

    public function testRoundTripsMillisecondsAndDatabaseValues(): void
    {
        $instant = self::at('2026-08-09T07:59:59.999Z');

        self::assertSame('2026-08-09T07:59:59.999Z', LocalTime::toIso(LocalTime::fromMilliseconds(LocalTime::toMilliseconds($instant))));
        self::assertSame('2026-08-09 07:59:59.999', LocalTime::toDatabase($instant));
        self::assertSame('2026-08-09T07:59:59.999Z', LocalTime::toIso(LocalTime::fromDatabase('2026-08-09 07:59:59.999')));
        self::assertSame('2026-08-09T07:59:59.000Z', LocalTime::toIso(LocalTime::fromDatabase('2026-08-09 07:59:59')));
    }

    public function testFormatsSlotTimesInZurich(): void
    {
        self::assertSame('08:00', LocalTime::formatSlotTime(self::at('2026-08-10T06:00:00.000Z')));
    }
}
