<?php

declare(strict_types=1);

namespace Arbeaute\Support;

use DateTimeImmutable;

/** L'heure courante, injectée pour que chaque règle de délai soit testable. */
interface Clock
{
    public function now(): DateTimeImmutable;
}
