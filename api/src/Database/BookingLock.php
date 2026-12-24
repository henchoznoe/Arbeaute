<?php

declare(strict_types=1);

namespace Arbeaute\Database;

use PDO;

/**
 * Verrou de réservation : la ligne `booking_settings`. Toute écriture qui crée
 * ou déplace un rendez-vous le prend avant de relire les créneaux, si bien que
 * deux réservations de la même heure se suivent au lieu de se croiser. Les
 * annulations le prennent aussi : elles relisent les soins de la visite. Les
 * triggers de `appointment` le prennent aussi, en dernier recours.
 */
final class BookingLock
{
    public static function acquire(PDO $pdo): void
    {
        Sql::run($pdo, "SELECT id FROM booking_settings WHERE id = 'default' FOR UPDATE");
    }
}
