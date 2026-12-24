<?php

declare(strict_types=1);

namespace Arbeaute\Admin;

use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Reservation\LocalTime;
use DateTimeImmutable;
use PDO;

/**
 * Port de `lib/admin/conflicts.ts` et `conflict-queries.ts` : les rendez-vous
 * confirmés à venir qui se superposent, qu'Arzu l'ait voulu ou non.
 *
 * Comparaison en UTC : les heures répétées au changement d'heure restent
 * distinctes.
 */
final class Conflicts
{
    /**
     * @param list<array{id: string, startsAt: DateTimeImmutable, endsAt: DateTimeImmutable, status: string}> $appointments
     * @return list<array{firstId: string, secondId: string, startsAt: DateTimeImmutable, endsAt: DateTimeImmutable}>
     */
    public static function find(array $appointments, ?DateTimeImmutable $now = null): array
    {
        $sorted = array_values(array_filter($appointments, static fn (array $appointment): bool => $appointment['status'] === 'CONFIRMED'));
        usort($sorted, static fn (array $a, array $b): int => [$a['startsAt'], $a['id']] <=> [$b['startsAt'], $b['id']]);

        $conflicts = [];
        $count = count($sorted);
        for ($i = 0; $i < $count; $i++) {
            $first = $sorted[$i];
            for ($j = $i + 1; $j < $count; $j++) {
                $second = $sorted[$j];
                if ($second['startsAt'] >= $first['endsAt']) {
                    break;
                }
                $startsAt = max($first['startsAt'], $second['startsAt']);
                $endsAt = min($first['endsAt'], $second['endsAt']);
                if ($startsAt >= $endsAt || ($now !== null && $endsAt <= $now)) {
                    continue;
                }
                $conflicts[] = [
                    'firstId' => $first['id'],
                    'secondId' => $second['id'],
                    'startsAt' => $startsAt,
                    'endsAt' => $endsAt,
                ];
            }
        }
        usort($conflicts, static fn (array $a, array $b): int => [$a['startsAt'], $a['firstId'], $a['secondId']] <=> [$b['startsAt'], $b['firstId'], $b['secondId']]);

        return $conflicts;
    }

    /**
     * Regroupe en grappes les rendez-vous reliés par au moins une superposition.
     *
     * @param list<array{firstId: string, secondId: string, startsAt: DateTimeImmutable, endsAt: DateTimeImmutable}> $conflicts
     * @return list<list<string>>
     */
    public static function group(array $conflicts): array
    {
        /** @var list<array<string, true>> $groups */
        $groups = [];
        foreach ($conflicts as $conflict) {
            $merged = [$conflict['firstId'] => true, $conflict['secondId'] => true];
            $kept = [];
            foreach ($groups as $group) {
                if (isset($group[$conflict['firstId']]) || isset($group[$conflict['secondId']])) {
                    $merged += $group;
                } else {
                    $kept[] = $group;
                }
            }
            $kept[] = $merged;
            $groups = $kept;
        }

        $firstIndex = static function (array $group) use ($conflicts): int {
            foreach ($conflicts as $index => $conflict) {
                if (isset($group[$conflict['firstId']])) {
                    return $index;
                }
            }

            return PHP_INT_MAX;
        };
        usort($groups, static fn (array $a, array $b): int => $firstIndex($a) <=> $firstIndex($b));

        return array_map(static fn (array $group): array => array_map('strval', array_keys($group)), $groups);
    }

    /**
     * Les superpositions encore à venir, lues en une seule requête.
     *
     * @return array{conflicts: list<array{firstId: string, secondId: string, startsAt: DateTimeImmutable, endsAt: DateTimeImmutable}>, groups: list<list<string>>}
     */
    public static function upcoming(PDO $pdo, DateTimeImmutable $now): array
    {
        $rows = Sql::rows(
            $pdo,
            "SELECT id, startsAt, endsAt, status FROM appointment WHERE status = 'CONFIRMED' AND endsAt > ? ORDER BY startsAt, id",
            [LocalTime::toDatabase($now)],
        );
        $intervals = array_map(static fn (array $row): array => [
            'id' => Row::string($row, 'id'),
            'startsAt' => LocalTime::fromDatabase(Row::string($row, 'startsAt')),
            'endsAt' => LocalTime::fromDatabase(Row::string($row, 'endsAt')),
            'status' => Row::string($row, 'status'),
        ], $rows);
        $conflicts = self::find($intervals, $now);

        return ['conflicts' => $conflicts, 'groups' => self::group($conflicts)];
    }
}
