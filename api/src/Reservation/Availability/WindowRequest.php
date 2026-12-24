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
        /** @var list<string> */
        public array $excludeAppointmentIds = [],
        public ?ServiceTimings $timings = null,
        public bool $withRealdeals = false,
        public ?string $validUntil = null,
        /** @var list<BookedAppointment> heures déjà choisies dans la même réservation */
        public array $busy = [],
    ) {
    }
}
