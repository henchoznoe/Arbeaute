<?php

declare(strict_types=1);

namespace Arbeaute\Reservation;

/** Port de `lib/reservation/realdeals.ts`. */
final class Realdeals
{
    public const string NAME = 'Bon Realdeals';
    public const string INSTRUCTION = 'Bon Realdeals à présenter sur place';
    public const string UNAVAILABLE = 'Le bon Realdeals ne peut plus être utilisé pour ce soin à cette date. Revenez au choix de la prestation ou appelez l’institut.';

    public static function acceptsOn(?string $validUntil, string $dateKey): bool
    {
        return $validUntil !== null && $validUntil !== '' && $dateKey <= $validUntil;
    }
}
