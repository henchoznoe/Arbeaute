<?php

declare(strict_types=1);

namespace Arbeaute\Reservation\Availability;

final readonly class WeeklyRange
{
    public function __construct(
        public int $dayOfWeek,
        public int $startMinute,
        public int $endMinute,
    ) {
    }
}
