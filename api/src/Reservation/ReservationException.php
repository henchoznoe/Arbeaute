<?php

declare(strict_types=1);

namespace Arbeaute\Reservation;

use RuntimeException;

/** `SLOT_UNAVAILABLE`, `APPOINTMENT_UNAVAILABLE`, `REALDEALS_UNAVAILABLE` ou `PACKAGE_EXPIRED`. */
final class ReservationException extends RuntimeException
{
    /** @param int|null $visitIndex la date en cause, à sa place dans la réservation reçue */
    public function __construct(public readonly string $reason, public readonly ?int $visitIndex = null)
    {
        parent::__construct($reason);
    }
}
