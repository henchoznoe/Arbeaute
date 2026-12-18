<?php

declare(strict_types=1);

namespace Arbeaute\Http;

use RuntimeException;

final class InvalidInput extends RuntimeException
{
    public function __construct(public readonly string $field)
    {
        parent::__construct("Champ invalide : {$field}");
    }
}
