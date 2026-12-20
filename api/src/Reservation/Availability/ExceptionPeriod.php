<?php

declare(strict_types=1);

namespace Arbeaute\Reservation\Availability;

use DateTimeImmutable;

/** Une ouverture exceptionnelle (`AVAILABLE`) ou une fermeture (`UNAVAILABLE`). */
final readonly class ExceptionPeriod
{
    public function __construct(
        public bool $opens,
        public DateTimeImmutable $startsAt,
        public DateTimeImmutable $endsAt,
    ) {
    }
}
