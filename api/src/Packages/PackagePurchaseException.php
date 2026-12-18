<?php

declare(strict_types=1);

namespace Arbeaute\Packages;

use RuntimeException;

/** `PACKAGE_UNAVAILABLE`, `SERVICE_NOT_ALLOWED` ou `SLOT_UNAVAILABLE`. */
final class PackagePurchaseException extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
