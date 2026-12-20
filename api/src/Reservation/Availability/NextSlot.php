<?php

declare(strict_types=1);

namespace Arbeaute\Reservation\Availability;

final readonly class NextSlot
{
    public function __construct(public string $dateKey, public Slot $slot)
    {
    }
}
