<?php

declare(strict_types=1);

namespace Arbeaute\Reservation\Availability;

/**
 * Tout ce qu'il faut pour calculer les créneaux d'une plage de jours, chargé
 * en une fois : sept jours coûtent les mêmes quatre requêtes qu'un seul.
 */
final readonly class AvailabilityWindow
{
    /**
     * @param list<WeeklyRange>       $weekly
     * @param list<ExceptionPeriod>   $exceptions
     * @param list<BookedAppointment> $appointments
     */
    public function __construct(
        public ServiceTimings $service,
        public ?string $validUntil,
        public array $weekly,
        public array $exceptions,
        public array $appointments,
    ) {
    }
}
