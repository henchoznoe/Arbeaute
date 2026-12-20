<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Security;

use Arbeaute\Reservation\BookingSettings;
use Arbeaute\Reservation\OpeningHours;
use Arbeaute\Security\RateLimiter;
use Arbeaute\Tests\Database\DatabaseTestCase;
use DateTimeImmutable;

final class RateLimiterTest extends DatabaseTestCase
{
    public function testCountsAttemptsPerKeyActionAndWindow(): void
    {
        $limiter = new RateLimiter($this->pdo, str_repeat('s', 32), static fn (): float => 1.0);
        $now = new DateTimeImmutable('2026-08-10T06:00:10.000Z');
        $check = fn (string $key, string $action = 'booking', ?DateTimeImmutable $at = null) => $limiter->check($action, $key, 2, 60_000, $at ?? $now);

        self::assertTrue($check('1.2.3.4')->allowed);
        $second = $check('1.2.3.4');
        self::assertSame([true, 0, 50], [$second->allowed, $second->remaining, $second->retryAfterSeconds]);
        self::assertFalse($check('1.2.3.4')->allowed);
        self::assertTrue($check('5.6.7.8')->allowed);
        self::assertTrue($check('1.2.3.4', 'login')->allowed);
        self::assertTrue($check('1.2.3.4', at: new DateTimeImmutable('2026-08-10T06:01:00.000Z'))->allowed);

        // La clé n'est jamais stockée en clair.
        self::assertSame(0, $this->rowCount('rate_limit_bucket', "keyHash LIKE '%1.2.3.4%'"));
    }

    public function testPurgesExpiredCountersOccasionally(): void
    {
        $now = new DateTimeImmutable('2026-08-10T06:00:00.000Z');
        (new RateLimiter($this->pdo, str_repeat('s', 32), static fn (): float => 1.0))->check('booking', 'old', 2, 60_000, $now->modify('-1 hour'));
        (new RateLimiter($this->pdo, str_repeat('s', 32), static fn (): float => 0.0))->check('booking', 'new', 2, 60_000, $now);

        self::assertSame(1, $this->rowCount('rate_limit_bucket'));
    }

    public function testReadsTheSettingsRowAndThePublicOpeningHours(): void
    {
        $this->settings(['minBookingNoticeHours' => 24, 'lateRequestsEnabled' => 1]);
        $this->insert('weekly_availability', ['id' => 'w1', 'dayOfWeek' => 1, 'startMinute' => 480, 'endMinute' => 690]);

        $settings = BookingSettings::load($this->pdo);
        self::assertSame([24, true], [$settings->minBookingNoticeHours, $settings->lateRequestsEnabled]);
        self::assertFalse($settings->withoutLateRequests()->lateRequestsEnabled);
        self::assertSame(['12 heures', '1 heure', '2 jours', '3 mois'], [BookingSettings::formatNotice(12), BookingSettings::formatNotice(1), BookingSettings::formatNotice(48), BookingSettings::formatHorizon(3)]);

        $hours = OpeningHours::load($this->pdo);
        self::assertSame(['day' => 'Lundi', 'ranges' => [['start' => '08:00', 'end' => '11:30']]], $hours[0]);
        self::assertSame(['day' => 'Dimanche', 'ranges' => []], $hours[6]);
    }
}
