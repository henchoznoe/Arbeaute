<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Reservation\Availability;

use Arbeaute\Reservation\Availability\PdoWindowLoader;
use Arbeaute\Reservation\Availability\ServiceTimings;
use Arbeaute\Reservation\Availability\WindowRequest;
use Arbeaute\Reservation\LocalTime;
use Arbeaute\Tests\Database\DatabaseTestCase;

/** Les quatre requêtes du moteur, contre MariaDB. */
final class PdoWindowLoaderTest extends DatabaseTestCase
{
    private function loader(): PdoWindowLoader
    {
        return new PdoWindowLoader($this->pdo);
    }

    public function testReadsOnlyVisibleBookableServicesWithoutAVoucher(): void
    {
        $this->service();
        $this->insert('service', ['id' => 'hidden', 'slug' => 'hidden', 'name' => 'Masqué', 'durationMinutes' => 30, 'priceCents' => 1, 'isVisible' => 0]);
        $this->insert('service', ['id' => 'archived', 'slug' => 'archived', 'name' => 'Archivé', 'durationMinutes' => 30, 'priceCents' => 1, 'isArchived' => 1]);

        self::assertNotNull($this->loader()->load(new WindowRequest('svc', '2026-08-10', '2026-08-10')));
        self::assertNull($this->loader()->load(new WindowRequest('hidden', '2026-08-10', '2026-08-10')));
        self::assertNull($this->loader()->load(new WindowRequest('archived', '2026-08-10', '2026-08-10')));
    }

    public function testAVoucherOpensAHiddenServiceUntilItsLastDayInAnActiveCategory(): void
    {
        $this->insert('service_category', ['id' => 'cat', 'slug' => 'cat', 'name' => 'Visage']);
        $this->insert('service', ['id' => 'deal', 'slug' => 'deal', 'name' => 'Offre', 'durationMinutes' => 45, 'priceCents' => 1, 'isVisible' => 0, 'categoryId' => 'cat', 'realdealsValidUntil' => '2026-08-31']);

        $window = $this->loader()->load(new WindowRequest('deal', '2026-08-10', '2026-08-10', withRealdeals: true));
        self::assertSame(45, $window?->service->durationMinutes);
        self::assertSame('2026-08-31', $window->validUntil);
        self::assertNull($this->loader()->load(new WindowRequest('deal', '2026-09-01', '2026-09-01', withRealdeals: true)));

        $this->pdo->exec("UPDATE service_category SET isActive = 0 WHERE id = 'cat'");
        self::assertNull($this->loader()->load(new WindowRequest('deal', '2026-08-10', '2026-08-10', withRealdeals: true)));
    }

    public function testLoadsExceptionsOfTheRangeAndConfirmedAppointmentsWithAOneDayMargin(): void
    {
        $this->service();
        $this->insert('weekly_availability', ['id' => 'w1', 'dayOfWeek' => 1, 'startMinute' => 480, 'endMinute' => 690]);
        $this->insert('availability_exception', ['id' => 'e1', 'groupId' => 'g', 'type' => 'UNAVAILABLE', 'startsAt' => '2026-08-10 10:00:00', 'endsAt' => '2026-08-10 11:00:00']);
        $this->insert('availability_exception', ['id' => 'e2', 'groupId' => 'g', 'type' => 'AVAILABLE', 'startsAt' => '2026-08-20 10:00:00', 'endsAt' => '2026-08-20 11:00:00']);
        // La veille au soir (dans la marge), le jour même, un annulé, un hors marge, et celui qu'on déplace.
        $this->appointment('eve', '2026-08-09 20:00:00', '2026-08-09 21:00:00');
        $this->appointment('same', '2026-08-10 07:00:00', '2026-08-10 08:00:00', ['preparationMinutes' => 10]);
        $this->appointment('cancelled', '2026-08-10 09:00:00', '2026-08-10 10:00:00', ['status' => 'CANCELLED']);
        $this->appointment('far', '2026-08-15 07:00:00', '2026-08-15 08:00:00');
        $this->appointment('moving', '2026-08-10 12:00:00', '2026-08-10 13:00:00');

        $window = $this->loader()->load(new WindowRequest('svc', '2026-08-10', '2026-08-10', excludeAppointmentIds: ['moving']));

        self::assertNotNull($window);
        self::assertCount(1, $window->weekly);
        self::assertSame(690, $window->weekly[0]->endMinute);
        self::assertCount(1, $window->exceptions);
        self::assertFalse($window->exceptions[0]->opens);
        self::assertSame('2026-08-10T10:00:00.000Z', LocalTime::toIso($window->exceptions[0]->startsAt));
        $starts = array_map(static fn ($appointment): string => LocalTime::toIso($appointment->startsAt), $window->appointments);
        sort($starts);
        self::assertSame(['2026-08-09T20:00:00.000Z', '2026-08-10T07:00:00.000Z'], $starts);
    }

    public function testRecordedTimingsBypassTheCatalogue(): void
    {
        $window = $this->loader()->load(new WindowRequest('archived-or-missing', '2026-08-10', '2026-08-10', timings: new ServiceTimings(30, 5, 5), validUntil: '2026-08-12'));

        self::assertSame(30, $window?->service->durationMinutes);
        self::assertSame('2026-08-12', $window->validUntil);
    }
}
