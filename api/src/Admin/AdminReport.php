<?php

declare(strict_types=1);

namespace Arbeaute\Admin;

use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Packages\PackageRules;
use Arbeaute\Reservation\LocalTime;
use Arbeaute\Support\French;
use DateTimeImmutable;
use PDO;

/**
 * Le bilan d'un mois (« 2026-12 ») ou d'une année (« 2026 »).
 *
 * Un rendez-vous confirmé dont l'heure est passée est une visite faite ; les
 * suivants sont « prévus » et comptés à part. Les montants sont ceux de la
 * réservation, pas ce qui a été encaissé.
 *
 * @phpstan-type Totals array{visits: int, revenueCents: int, workedMinutes: int, absences: int, people: int, newPeople: int, plannedVisits: int, plannedCents: int}
 */
final class AdminReport
{
    private const int QUARTER = 15;
    private const int MONTHS_SHOWN = 12;

    public static function isPeriod(string $value): bool
    {
        return preg_match('/^20\d{2}$/', $value) === 1 || preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $value) === 1;
    }

    /** @return array{from: string, to: string} le premier jour, et celui qui suit le dernier */
    public static function bounds(string $period): array
    {
        $isYear = strlen($period) === 4;
        $first = $isYear ? "{$period}-01" : $period;

        return ['from' => "{$first}-01", 'to' => self::addMonths($first, $isYear ? 12 : 1) . '-01'];
    }

    /** @return array<string, mixed> */
    public static function build(PDO $pdo, string $period, DateTimeImmutable $now): array
    {
        $isYear = strlen($period) === 4;
        $first = $isYear ? "{$period}-01" : $period;
        $length = $isYear ? 12 : 1;
        $next = self::addMonths($first, $length);
        $previous = self::addMonths($first, -$length);
        // L'année montre ses douze mois ; un mois, les onze qui le précèdent aussi.
        $chart = $isYear ? $first : self::addMonths($first, 1 - self::MONTHS_SHOWN);
        $rows = self::rows($pdo, min($previous, $chart), $next);
        $within = static fn (string $from, string $to): array => array_values(array_filter($rows, static fn (array $row): bool => $row['month'] >= $from && $row['month'] < $to));
        $firstVisits = self::firstVisits($pdo);
        $current = $within($first, $next);
        $thisMonth = substr(LocalTime::localDateKey($now), 0, 7);
        $earlier = $within($previous, $first);

        $months = [];
        for ($index = 0; $index < self::MONTHS_SHOWN; $index++) {
            $month = self::addMonths($chart, $index);
            $totals = self::totals($within($month, self::addMonths($month, 1)), $firstVisits, $month, $now);
            $months[] = ['month' => $month, 'revenueCents' => $totals['revenueCents'], 'plannedCents' => $totals['plannedCents']];
        }

        return [
            'period' => $period,
            'thisMonth' => $thisMonth,
            'totals' => self::totals($current, $firstVisits, $first, $now),
            // Une période en cours, comparée à une période entière, semblerait toujours mauvaise.
            'previous' => $next > $thisMonth || $earlier === [] ? null : self::totals($earlier, $firstVisits, $previous, $now),
            'months' => $months,
            'services' => self::services($current, $now),
            'hours' => self::hours($pdo, $current, $first, $next, $now),
        ];
    }

    /** @return list<array{month: string, status: string, startsAt: DateTimeImmutable, endsAt: DateTimeImmutable, minutes: int, cents: int, customerId: ?string, visit: string, label: string}> */
    private static function rows(PDO $pdo, string $fromMonth, string $toMonth): array
    {
        return array_map(static function (array $row): array {
            $startsAt = LocalTime::fromDatabase(Row::string($row, 'startsAt'));
            $package = Row::nullableString($row, 'packageNameSnapshot');

            return [
                'month' => substr(LocalTime::localDateKey($startsAt), 0, 7),
                'status' => Row::string($row, 'status'),
                'startsAt' => $startsAt,
                'endsAt' => LocalTime::fromDatabase(Row::string($row, 'endsAt')),
                'minutes' => Row::int($row, 'serviceDurationMinutes'),
                'cents' => PackageRules::appointmentRevenueCents(
                    Row::int($row, 'servicePriceCents'),
                    Row::bool($row, 'hasRealdeals'),
                    $row['recognisedPriceCents'] === null ? null : Row::int($row, 'recognisedPriceCents'),
                    $package !== null,
                ),
                'customerId' => Row::nullableString($row, 'customerId'),
                'visit' => Row::string($row, 'visitKey'),
                // Le prix d'un forfait tombe d'un coup sur sa première séance : il
                // gonflerait le soin de ce jour-là.
                'label' => $package === null ? French::serviceLabel(Row::string($row, 'serviceNameSnapshot'), Row::nullableString($row, 'categoryName')) : (mb_stripos($package, 'forfait') === 0 ? $package : "Forfait {$package}"),
            ];
        }, Sql::rows(
            $pdo,
            "SELECT a.status, a.startsAt, a.endsAt, a.serviceDurationMinutes, a.servicePriceCents, a.hasRealdeals, a.customerId, a.serviceNameSnapshot,
                    COALESCE(a.visitId, a.id) AS visitKey, c.name AS categoryName, rp.packagePriceCents AS recognisedPriceCents, sp.packageNameSnapshot
               FROM appointment a JOIN service s ON s.id = a.serviceId
               LEFT JOIN service_category c ON c.id = s.categoryId
               LEFT JOIN customer_package rp ON rp.revenueAppointmentId = a.id
               LEFT JOIN package_session ps ON ps.appointmentId = a.id
               LEFT JOIN customer_package sp ON sp.id = ps.customerPackageId
              WHERE a.status <> 'CANCELLED' AND a.startsAt >= ? AND a.startsAt < ? ORDER BY a.startsAt",
            [LocalTime::toDatabase(self::start($fromMonth)), LocalTime::toDatabase(self::start($toMonth))],
        ));
    }

    /** @return array<string, string> le mois de la première venue de chaque personne */
    private static function firstVisits(PDO $pdo): array
    {
        $months = [];
        foreach (Sql::rows($pdo, "SELECT customerId, MIN(startsAt) AS firstStartsAt FROM appointment WHERE customerId IS NOT NULL AND status IN ('CONFIRMED', 'COMPLETED') GROUP BY customerId") as $row) {
            $months[Row::string($row, 'customerId')] = substr(LocalTime::localDateKey(LocalTime::fromDatabase(Row::string($row, 'firstStartsAt'))), 0, 7);
        }

        return $months;
    }

    /**
     * @param list<array{month: string, status: string, startsAt: DateTimeImmutable, endsAt: DateTimeImmutable, minutes: int, cents: int, customerId: ?string, visit: string, label: string}> $rows
     * @param array<string, string> $firstVisits
     * @return Totals
     */
    private static function totals(array $rows, array $firstVisits, string $firstMonth, DateTimeImmutable $now): array
    {
        $done = array_filter($rows, static fn (array $row): bool => self::isDone($row, $now));
        $planned = array_filter($rows, static fn (array $row): bool => $row['status'] === 'CONFIRMED' && $row['endsAt'] > $now);
        $absent = array_filter($rows, static fn (array $row): bool => $row['status'] === 'NO_SHOW');
        $people = array_unique(array_filter(array_column($done, 'customerId'), static fn (?string $id): bool => $id !== null));

        return [
            'visits' => count(array_unique(array_column($done, 'visit'))),
            'revenueCents' => array_sum(array_column($done, 'cents')),
            'workedMinutes' => array_sum(array_column($done, 'minutes')),
            'absences' => count(array_unique(array_column($absent, 'visit'))),
            'people' => count($people),
            'newPeople' => count(array_filter($people, static fn (string $id): bool => ($firstVisits[$id] ?? '') >= $firstMonth)),
            'plannedVisits' => count(array_unique(array_column($planned, 'visit'))),
            'plannedCents' => array_sum(array_column($planned, 'cents')),
        ];
    }

    /** @param array{status: string, endsAt: DateTimeImmutable, ...} $row */
    private static function isDone(array $row, DateTimeImmutable $now): bool
    {
        return $row['status'] === 'COMPLETED' || ($row['status'] === 'CONFIRMED' && $row['endsAt'] <= $now);
    }

    /**
     * Du soin qui rapporte le plus à celui qui rapporte le moins.
     *
     * @param list<array{month: string, status: string, startsAt: DateTimeImmutable, endsAt: DateTimeImmutable, minutes: int, cents: int, customerId: ?string, visit: string, label: string}> $rows
     * @return list<array{label: string, count: int, revenueCents: int}>
     */
    private static function services(array $rows, DateTimeImmutable $now): array
    {
        $services = [];
        foreach ($rows as $row) {
            if (self::isDone($row, $now)) {
                $known = $services[$row['label']] ?? ['label' => $row['label'], 'count' => 0, 'revenueCents' => 0];
                $services[$row['label']] = ['label' => $row['label'], 'count' => $known['count'] + 1, 'revenueCents' => $known['revenueCents'] + $row['cents']];
            }
        }
        usort($services, static fn (array $a, array $b): int => [$b['revenueCents'], $b['count'], $a['label']] <=> [$a['revenueCents'], $a['count'], $b['label']]);

        return $services;
    }

    /**
     * Le temps ouvert et le temps pris, par jour de la semaine et par heure,
     * jusqu'à maintenant. Compté par quarts d'heure de l'horloge de Bulle.
     *
     * L'horaire de la semaine n'a pas d'historique : c'est celui d'aujourd'hui.
     *
     * @param list<array{month: string, status: string, startsAt: DateTimeImmutable, endsAt: DateTimeImmutable, minutes: int, cents: int, customerId: ?string, visit: string, label: string}> $rows
     * @return list<array{dayOfWeek: int, hour: int, openMinutes: int, bookedMinutes: int}>
     */
    private static function hours(PDO $pdo, array $rows, string $fromMonth, string $toMonth, DateTimeImmutable $now): array
    {
        $today = LocalTime::localDateKey($now);
        $lastDay = min(LocalTime::addLocalDays("{$toMonth}-01", -1), LocalTime::addLocalDays($today, -1));
        $firstDay = "{$fromMonth}-01";
        // Avant le premier rendez-vous connu, tout semblerait calme.
        $known = Sql::rows($pdo, "SELECT MIN(startsAt) AS firstStartsAt FROM appointment WHERE status <> 'CANCELLED'")[0] ?? [];
        $knownStart = Row::nullableString($known, 'firstStartsAt');
        if ($knownStart === null || $lastDay < $firstDay) {
            return [];
        }
        $firstDay = max($firstDay, LocalTime::localDateKey(LocalTime::fromDatabase($knownStart)));
        if ($lastDay < $firstDay) {
            return [];
        }

        $open = [];
        $weekly = [];
        foreach (AdminAvailability::weekly($pdo) as $range) {
            $weekly[$range['dayOfWeek']][] = [$range['startMinute'], $range['endMinute']];
        }
        foreach (LocalTime::dateKeysInRange($firstDay, $lastDay) as $dateKey) {
            foreach ($weekly[LocalTime::localDayOfWeek($dateKey)] ?? [] as [$start, $end]) {
                for ($minute = $start; $minute < $end; $minute += self::QUARTER) {
                    $open[$dateKey][intdiv($minute, self::QUARTER)] = true;
                }
            }
        }
        $exceptions = Sql::rows(
            $pdo,
            // `AVAILABLE` d'abord : une fermeture l'emporte sur une ouverture.
            "SELECT type, startsAt, endsAt FROM availability_exception WHERE startsAt < ? AND endsAt > ? ORDER BY type = 'UNAVAILABLE'",
            [LocalTime::toDatabase(LocalTime::localDayBounds($lastDay)['end']), LocalTime::toDatabase(LocalTime::localDayBounds($firstDay)['start'])],
        );
        foreach ($exceptions as $exception) {
            foreach (self::quarters(LocalTime::fromDatabase(Row::string($exception, 'startsAt')), LocalTime::fromDatabase(Row::string($exception, 'endsAt'))) as [$dateKey, $quarter]) {
                if (Row::string($exception, 'type') === 'UNAVAILABLE') {
                    unset($open[$dateKey][$quarter]);
                } elseif ($dateKey >= $firstDay && $dateKey <= $lastDay) {
                    $open[$dateKey][$quarter] = true;
                }
            }
        }
        $booked = [];
        foreach ($rows as $row) {
            if ($row['status'] !== 'NO_SHOW') {
                foreach (self::quarters($row['startsAt'], $row['endsAt']) as [$dateKey, $quarter]) {
                    $booked[$dateKey][$quarter] = true;
                }
            }
        }

        $cells = [];
        foreach ($open as $dateKey => $quarters) {
            $day = LocalTime::localDayOfWeek($dateKey);
            foreach (array_keys($quarters) as $quarter) {
                $hour = intdiv($quarter * self::QUARTER, 60);
                $cell = $cells["{$day}-{$hour}"] ?? ['dayOfWeek' => $day, 'hour' => $hour, 'openMinutes' => 0, 'bookedMinutes' => 0];
                $cell['openMinutes'] += self::QUARTER;
                $cell['bookedMinutes'] += isset($booked[$dateKey][$quarter]) ? self::QUARTER : 0;
                $cells["{$day}-{$hour}"] = $cell;
            }
        }
        // Lundi d'abord.
        usort($cells, static fn (array $a, array $b): int => [($a['dayOfWeek'] + 6) % 7, $a['hour']] <=> [($b['dayOfWeek'] + 6) % 7, $b['hour']]);

        return $cells;
    }

    /** @return iterable<array{string, int}> le jour et le rang de chaque quart d'heure */
    private static function quarters(DateTimeImmutable $start, DateTimeImmutable $end): iterable
    {
        for ($cursor = $start; $cursor < $end; $cursor = $cursor->modify('+' . self::QUARTER . ' minutes')) {
            $local = $cursor->setTimezone(LocalTime::zone());
            yield [$local->format('Y-m-d'), intdiv((int) $local->format('G') * 60 + (int) $local->format('i'), self::QUARTER)];
        }
    }

    private static function start(string $month): DateTimeImmutable
    {
        return LocalTime::localDayBounds("{$month}-01")['start'];
    }

    private static function addMonths(string $month, int $amount): string
    {
        $index = (int) substr($month, 0, 4) * 12 + (int) substr($month, 5) - 1 + $amount;

        return sprintf('%04d-%02d', intdiv($index, 12), $index % 12 + 1);
    }
}
