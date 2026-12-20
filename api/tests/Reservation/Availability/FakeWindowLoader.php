<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Reservation\Availability;

use Arbeaute\Reservation\Availability\AvailabilityWindow;
use Arbeaute\Reservation\Availability\BookedAppointment;
use Arbeaute\Reservation\Availability\ExceptionPeriod;
use Arbeaute\Reservation\Availability\ServiceTimings;
use Arbeaute\Reservation\Availability\WeeklyRange;
use Arbeaute\Reservation\Availability\WindowLoader;
use Arbeaute\Reservation\Availability\WindowRequest;

/** Remplace la base, comme `makeDatabase` dans les tests Vitest, et compte les chargements. */
final class FakeWindowLoader implements WindowLoader
{
    /** @var list<WindowRequest> */
    public array $requests = [];

    /**
     * @param list<WeeklyRange>|null  $weekly
     * @param list<ExceptionPeriod>   $exceptions
     * @param list<BookedAppointment> $appointments
     */
    public function __construct(
        private int $durationMinutes = 30,
        private int $preparationMinutes = 0,
        private int $cleanupMinutes = 0,
        private ?string $realdealsValidUntil = null,
        private ?array $weekly = null,
        private array $exceptions = [],
        private array $appointments = [],
        private bool $bookable = true,
    ) {
    }

    public function load(WindowRequest $request): ?AvailabilityWindow
    {
        $this->requests[] = $request;
        if (!$this->bookable) {
            return null;
        }

        $timings = $request->timings ?? new ServiceTimings($this->durationMinutes, $this->preparationMinutes, $this->cleanupMinutes);
        $validUntil = $request->timings !== null ? $request->validUntil : ($request->withRealdeals ? $this->realdealsValidUntil : null);
        $weekly = $this->weekly ?? [new WeeklyRange(1, 8 * 60, 11 * 60 + 30), new WeeklyRange(1, 13 * 60 + 30, 18 * 60 + 30)];

        return new AvailabilityWindow($timings, $validUntil, $weekly, $this->exceptions, $this->appointments);
    }
}
