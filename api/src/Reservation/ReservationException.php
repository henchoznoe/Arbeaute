<?php

declare(strict_types=1);

namespace Arbeaute\Reservation;

use RuntimeException;

/** `SLOT_UNAVAILABLE`, `APPOINTMENT_UNAVAILABLE` ou `REALDEALS_UNAVAILABLE`. */
final class ReservationException extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
