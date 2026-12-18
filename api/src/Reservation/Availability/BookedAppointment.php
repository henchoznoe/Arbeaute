<?php

declare(strict_types=1);

namespace Arbeaute\Reservation\Availability;

use DateTimeImmutable;

final readonly class BookedAppointment
{
    public function __construct(
        public DateTimeImmutable $startsAt,
        public DateTimeImmutable $endsAt,
        public int $preparationMinutes = 0,
        public int $cleanupMinutes = 0,
    ) {
    }
}
