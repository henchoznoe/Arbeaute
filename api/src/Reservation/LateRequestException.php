<?php

declare(strict_types=1);

namespace Arbeaute\Reservation;

use RuntimeException;

/**
 * `SLOT_NOT_ON_REQUEST`, `EXPIRED`, `REQUESTS_DISABLED`, `REALDEALS_UNAVAILABLE`,
 * `TOO_MANY_PENDING`, `REQUEST_NOT_FOUND`, `ALREADY_DECIDED` ou `OVERLAP`.
 */
final class LateRequestException extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
