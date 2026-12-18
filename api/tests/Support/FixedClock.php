<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Support;

use Arbeaute\Support\Clock;
use DateTimeImmutable;

final class FixedClock implements Clock
{
    public function __construct(public DateTimeImmutable $now)
    {
    }

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }
}
