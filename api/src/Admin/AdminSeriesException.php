<?php

declare(strict_types=1);

namespace Arbeaute\Admin;

use RuntimeException;

/**
 * Une répétition refusée en bloc, avec l'aperçu à jour pour que l'écran
 * montre les dates en cause.
 */
final class AdminSeriesException extends RuntimeException
{
    public const string CONFLICT = 'CONFLICT';
    public const string OUTSIDE_HOURS = 'OUTSIDE_HOURS';

    /**
     * @param array{occurrences: list<array{index: int, date: string, time: string, endsAtTime: string, occupiedStartsAtTime: string, occupiedEndsAtTime: string, conflictTime: string|null, outsidePublicHours: bool}>, conflictCount: int, outsidePublicHoursCount: int} $preview
     */
    public function __construct(public readonly string $reason, public readonly array $preview)
    {
        parent::__construct($reason);
    }
}
