<?php

declare(strict_types=1);

namespace Arbeaute\Reservation\Availability;

/** Ce que le chargeur doit lire pour une plage de jours. */
final readonly class WindowRequest
{
    public function __construct(
        public string $serviceId,
        public string $fromDateKey,
        public string $toDateKey,
        public ?string $excludeAppointmentId = null,
        public ?ServiceTimings $timings = null,
        public bool $withRealdeals = false,
        public ?string $validUntil = null,
    ) {
    }
}
