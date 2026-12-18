<?php

declare(strict_types=1);

namespace Arbeaute\Reservation\Availability;

final readonly class ServiceTimings
{
    public function __construct(
        public int $durationMinutes,
        public int $preparationMinutes = 0,
        public int $cleanupMinutes = 0,
    ) {
    }
}
