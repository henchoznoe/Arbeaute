<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Packages;

use Arbeaute\Packages\PackageRules;
use Arbeaute\Reservation\LocalTime;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/** Port de `tests/packages/domain.test.ts`. */
final class PackageRulesTest extends TestCase
{
    public function testCountsBookedSessionsAndThoseAwaitingADecision(): void
    {
        self::assertSame(['used' => 2, 'remaining' => 3, 'decisions' => 1], PackageRules::creditSummary(5, ['COUNTED', 'DECISION_REQUIRED', 'RETURNED']));
    }

    public function testCountsTwelveMonthsAfterTheFirstSessionAndHonoursAnExtension(): void
    {
        $start = new DateTimeImmutable('2026-09-14T08:00:00Z');
        self::assertSame('2027-09-14T08:00:00.000Z', LocalTime::toIso(PackageRules::expiry($start, 12, null) ?? $start));

        $override = new DateTimeImmutable('2028-01-01T00:00:00Z');
        self::assertSame($override, PackageRules::expiry($start, 12, $override));
        self::assertNull(PackageRules::expiry(null, 12, null));
    }

    public function testAcceptsOnlyTheThreeInstallmentChoices(): void
    {
        foreach ([1, 2, 3] as $count) {
            self::assertTrue(PackageRules::isInstallmentCount($count));
        }
        self::assertFalse(PackageRules::isInstallmentCount(4));
        self::assertSame('Paiement en une fois', PackageRules::formatInstallmentChoice(1));
        self::assertSame('Paiement en 3 fois', PackageRules::formatInstallmentChoice(3));
    }

    public function testCountsThePackageOnceOnItsRevenueAppointment(): void
    {
        self::assertSame(170_000, PackageRules::appointmentRevenueCents(58_000, recognisedPackagePriceCents: 170_000));
        self::assertSame(58_000, PackageRules::appointmentRevenueCents(58_000));
        self::assertSame(0, PackageRules::appointmentRevenueCents(58_000, isPackageSession: true));
        self::assertSame(0, PackageRules::appointmentRevenueCents(58_000, hasRealdeals: true));
    }
}
