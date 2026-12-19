<?php

declare(strict_types=1);

namespace Arbeaute\Admin;

use RuntimeException;

/** Refus métier d'une écriture de l'administration ; le contrôleur le traduit en message. */
final class AdminException extends RuntimeException
{
    public const string NOT_FOUND = 'NOT_FOUND';
    public const string INVALID_TRANSITION = 'INVALID_TRANSITION';
    public const string OVERLAP = 'OVERLAP';

    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
