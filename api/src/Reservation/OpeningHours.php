<?php

declare(strict_types=1);

namespace Arbeaute\Reservation;

use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use PDO;

/** Port de `lib/reservation/opening-hours.ts` : les horaires publics, tirés de l'agenda. */
final class OpeningHours
{
    private const array DAY_LABELS = ['Dimanche', 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi'];

    /** Lundi → dimanche, comme affiché au public. */
    private const array DISPLAY_ORDER = [1, 2, 3, 4, 5, 6, 0];

    /** @return list<array{day: string, ranges: list<array{start: string, end: string}>}> */
    public static function load(PDO $pdo): array
    {
        $rows = Sql::rows($pdo, 'SELECT dayOfWeek, startMinute, endMinute FROM weekly_availability ORDER BY dayOfWeek, startMinute');
        $days = [];
        foreach (self::DISPLAY_ORDER as $dayOfWeek) {
            $ranges = [];
            foreach ($rows as $row) {
                if (Row::int($row, 'dayOfWeek') === $dayOfWeek) {
                    $ranges[] = ['start' => self::formatMinute(Row::int($row, 'startMinute')), 'end' => self::formatMinute(Row::int($row, 'endMinute'))];
                }
            }
            $days[] = ['day' => self::DAY_LABELS[$dayOfWeek], 'ranges' => $ranges];
        }

        return $days;
    }

    public static function formatMinute(int $minute): string
    {
        return sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60);
    }
}
