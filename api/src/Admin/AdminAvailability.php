<?php

declare(strict_types=1);

namespace Arbeaute\Admin;

use Arbeaute\Audit\Audit;
use Arbeaute\Catalog\Publication;
use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Database\Transaction;
use Arbeaute\Reservation\LocalTime;
use Arbeaute\Support\Id;
use DateTimeImmutable;
use PDO;

/**
 * Port des actions d'horaires de `lib/actions/admin-agenda.ts` et de
 * `lib/admin/availability-exceptions.ts` : la semaine habituelle, et les
 * ouvertures ou fermetures exceptionnelles, saisies par périodes.
 *
 * Refuse avec un code d'erreur (`invalid-range`, `overlap-range`,
 * `invalid-exception`, `overlap-exception`, `already-closed`, `range-too-long`) que l'écran
 * traduit, comme le faisait le paramètre `?error=` de la version Next.js.
 */
final class AdminAvailability
{
    /** Une période plus longue se découpe : six mois couvrent toutes les vacances. */
    public const int MAX_EXCEPTION_RANGE_DAYS = 180;
    private const int DAY_MINUTES = 24 * 60;

    public static function addWeekly(PDO $pdo, int $dayOfWeek, int $startMinute, int $endMinute): string
    {
        if ($dayOfWeek < 0 || $dayOfWeek > 6 || $startMinute < 0 || $endMinute > self::DAY_MINUTES || $startMinute >= $endMinute) {
            throw new AdminException('invalid-range');
        }

        return Transaction::run($pdo, static function (PDO $pdo) use ($dayOfWeek, $startMinute, $endMinute): string {
            $overlap = Sql::int($pdo, 'SELECT COUNT(*) FROM weekly_availability WHERE dayOfWeek = ? AND startMinute < ? AND endMinute > ? FOR UPDATE', [$dayOfWeek, $endMinute, $startMinute]);
            if ($overlap > 0) {
                throw new AdminException('overlap-range');
            }
            $id = Id::generate();
            Sql::run($pdo, 'INSERT INTO weekly_availability (id, dayOfWeek, startMinute, endMinute) VALUES (?, ?, ?, ?)', [$id, $dayOfWeek, $startMinute, $endMinute]);
            Audit::write($pdo, 'ADMIN', 'admin', 'WEEKLY_AVAILABILITY', $id, 'CREATED', "Jour {$dayOfWeek}", after: ['dayOfWeek' => $dayOfWeek, 'startMinute' => $startMinute, 'endMinute' => $endMinute]);
            // Les horaires habituels figurent dans le pied de page et le JSON-LD.
            Publication::request($pdo);

            return $id;
        });
    }

    public static function removeWeekly(PDO $pdo, string $id): void
    {
        Transaction::run($pdo, static function (PDO $pdo) use ($id): void {
            $row = Sql::rows($pdo, 'SELECT dayOfWeek, startMinute, endMinute FROM weekly_availability WHERE id = ? FOR UPDATE', [$id])[0]
                ?? throw new AdminException(AdminException::NOT_FOUND);
            Sql::run($pdo, 'DELETE FROM weekly_availability WHERE id = ?', [$id]);
            $day = Row::int($row, 'dayOfWeek');
            Audit::write($pdo, 'ADMIN', 'admin', 'WEEKLY_AVAILABILITY', $id, 'DELETED', "Jour {$day}", before: [
                'dayOfWeek' => $day,
                'startMinute' => Row::int($row, 'startMinute'),
                'endMinute' => Row::int($row, 'endMinute'),
            ]);
            Publication::request($pdo);
        });
    }

    /**
     * Crée une période d'un coup : la même plage chaque jour entre deux dates,
     * la journée entière, des vacances (fermeture « Vacances »), ou les heures
     * habituelles d'un jour de semaine recopiées sur une date.
     *
     * @param array{type: string, date: string, endDate: ?string, startMinute: ?int, endMinute: ?int, label: ?string, shortcut: string, copyDayOfWeek: ?int} $input
     */
    public static function addExceptionGroup(PDO $pdo, array $input): int
    {
        if (!in_array($input['type'], ['AVAILABLE', 'UNAVAILABLE'], true)
            || !in_array($input['shortcut'], ['CUSTOM', 'ALL_DAY', 'COPY_WEEKLY', 'VACATION'], true)
            || !LocalTime::isDateKey($input['date'])
            || ($input['endDate'] !== null && !LocalTime::isDateKey($input['endDate']))) {
            throw new AdminException('invalid-exception');
        }
        $label = $input['label'] ?? ($input['shortcut'] === 'VACATION' ? 'Vacances' : null);
        $rows = [];
        if ($input['shortcut'] === 'COPY_WEEKLY') {
            if ($input['copyDayOfWeek'] === null) {
                throw new AdminException('invalid-exception');
            }
            $ranges = Sql::rows($pdo, 'SELECT startMinute, endMinute FROM weekly_availability WHERE dayOfWeek = ? ORDER BY startMinute', [$input['copyDayOfWeek']]);
            if ($ranges === []) {
                throw new AdminException('invalid-exception');
            }
            foreach ($ranges as $range) {
                $rows[] = [
                    'type' => 'AVAILABLE',
                    'startsAt' => LocalTime::localDateMinuteToUtc($input['date'], Row::int($range, 'startMinute')),
                    'endsAt' => LocalTime::localDateMinuteToUtc($input['date'], Row::int($range, 'endMinute')),
                    'label' => $label ?? 'Horaires copiés',
                ];
            }
        } else {
            $allDay = $input['shortcut'] === 'ALL_DAY' || $input['shortcut'] === 'VACATION';
            if (!$allDay && ($input['startMinute'] === null || $input['endMinute'] === null)) {
                throw new AdminException('invalid-exception');
            }
            $endDate = $input['endDate'] ?? $input['date'];
            if ($endDate < $input['date']) {
                throw new AdminException('invalid-exception');
            }
            // Compté avant d'énumérer les jours : une fin saisie en 2036 ne
            // doit pas faire tourner la boucle sur dix ans.
            $dayCount = (int) (new DateTimeImmutable($input['date']))->diff(new DateTimeImmutable($endDate))->days + 1;
            if ($dayCount > self::MAX_EXCEPTION_RANGE_DAYS) {
                throw new AdminException('range-too-long');
            }
            $dates = LocalTime::dateKeysInRange($input['date'], $endDate);
            $startMinute = $allDay ? 0 : (int) $input['startMinute'];
            $endMinute = $allDay ? self::DAY_MINUTES : (int) $input['endMinute'];
            if ($startMinute >= $endMinute || $startMinute < 0 || $endMinute > self::DAY_MINUTES) {
                throw new AdminException('invalid-exception');
            }
            foreach ($dates as $dateKey) {
                $rows[] = [
                    'type' => $input['shortcut'] === 'VACATION' ? 'UNAVAILABLE' : $input['type'],
                    'startsAt' => LocalTime::localDateMinuteToUtc($dateKey, $startMinute),
                    'endsAt' => $endMinute === self::DAY_MINUTES
                        ? LocalTime::localDateMinuteToUtc(LocalTime::addLocalDays($dateKey, 1), 0)
                        : LocalTime::localDateMinuteToUtc($dateKey, $endMinute),
                    'label' => $label,
                ];
            }
        }

        return Transaction::run($pdo, static function (PDO $pdo) use ($rows, $label): int {
            // Une fermeture couvre une ouverture ou une pause, en entier : boucher
            // seulement le reste rouvrirait l'heure de la pause le jour où on la
            // retire. Elle n'est refusée que si elle ne ferme rien de plus.
            $adds = false;
            foreach ($rows as $row) {
                if ($row['type'] === 'UNAVAILABLE') {
                    $adds = !self::isClosed($pdo, $row['startsAt'], $row['endsAt']) || $adds;
                    continue;
                }
                $adds = true;
                $overlap = Sql::int(
                    $pdo,
                    'SELECT COUNT(*) FROM availability_exception WHERE startsAt < ? AND endsAt > ? FOR UPDATE',
                    [LocalTime::toDatabase($row['endsAt']), LocalTime::toDatabase($row['startsAt'])],
                );
                if ($overlap > 0) {
                    throw new AdminException('overlap-exception');
                }
            }
            if (!$adds) {
                throw new AdminException('already-closed');
            }
            $groupId = Id::generate();
            $firstId = null;
            foreach ($rows as $row) {
                $id = Id::generate();
                $firstId ??= $id;
                Sql::run(
                    $pdo,
                    'INSERT INTO availability_exception (id, groupId, type, startsAt, endsAt, label) VALUES (?, ?, ?, ?, ?, ?)',
                    [$id, $groupId, $row['type'], LocalTime::toDatabase($row['startsAt']), LocalTime::toDatabase($row['endsAt']), $row['label']],
                );
            }
            $last = $rows[count($rows) - 1];
            Audit::write($pdo, 'ADMIN', 'admin', 'AVAILABILITY_EXCEPTION', (string) $firstId, 'CREATED', $label ?? count($rows) . ' plage(s)', after: [
                'type' => $rows[0]['type'],
                'from' => LocalTime::toIso($rows[0]['startsAt']),
                'to' => LocalTime::toIso($last['endsAt']),
                'count' => count($rows),
            ]);

            return count($rows);
        });
    }

    /** Les fermetures déjà posées couvrent-elles toute cette plage, à elles toutes ? */
    private static function isClosed(PDO $pdo, DateTimeImmutable $startsAt, DateTimeImmutable $endsAt): bool
    {
        $closures = Sql::rows(
            $pdo,
            "SELECT startsAt, endsAt FROM availability_exception WHERE type = 'UNAVAILABLE' AND startsAt < ? AND endsAt > ? ORDER BY startsAt FOR UPDATE",
            [LocalTime::toDatabase($endsAt), LocalTime::toDatabase($startsAt)],
        );
        foreach ($closures as $closure) {
            if (LocalTime::fromDatabase(Row::string($closure, 'startsAt')) > $startsAt) {
                return false;
            }
            $startsAt = max($startsAt, LocalTime::fromDatabase(Row::string($closure, 'endsAt')));
        }

        return $startsAt >= $endsAt;
    }

    /**
     * Les soins des visites qui n'ont pas commencé, sans dire de qui : l'écran
     * des horaires compte ceux qui tombent pendant une fermeture. `visit` réunit
     * les soins d'une même venue, comme « Prévenir une journée » (`AdminDay`).
     *
     * @return list<array{visit: string, startsAt: string, endsAt: string}>
     */
    public static function upcomingVisits(PDO $pdo, DateTimeImmutable $now): array
    {
        return array_map(static fn (array $row): array => [
            'visit' => Row::string($row, 'visit'),
            'startsAt' => LocalTime::toIso(LocalTime::fromDatabase(Row::string($row, 'startsAt'))),
            'endsAt' => LocalTime::toIso(LocalTime::fromDatabase(Row::string($row, 'endsAt'))),
        ], Sql::rows(
            $pdo,
            "SELECT CONCAT(COALESCE(a.visitId, a.id), '/', COALESCE(a.customerId, '')) AS visit, a.startsAt, a.endsAt
               FROM appointment a WHERE a.status = 'CONFIRMED' AND a.startsAt > ?
                AND NOT EXISTS (SELECT 1 FROM appointment s WHERE s.visitId = a.visitId AND s.customerId <=> a.customerId AND s.status = 'CONFIRMED' AND s.startsAt <= ?)
              ORDER BY a.startsAt, a.id",
            [LocalTime::toDatabase($now), LocalTime::toDatabase($now)],
        ));
    }

    /**
     * Ferme ce qui reste ouvert d'une journée, à partir de `$from` : une pause
     * déjà posée ne doit pas empêcher de fermer le reste.
     */
    public static function closeDay(PDO $pdo, string $dateKey, string $label, DateTimeImmutable $from): void
    {
        ['start' => $dayStart, 'end' => $dayEnd] = LocalTime::localDayBounds($dateKey);
        Transaction::run($pdo, static function (PDO $pdo) use ($label, $from, $dayStart, $dayEnd): void {
            $cursor = max($dayStart, $from);
            $gaps = [];
            $closures = Sql::rows($pdo, "SELECT startsAt, endsAt FROM availability_exception WHERE type = 'UNAVAILABLE' AND startsAt < ? AND endsAt > ? ORDER BY startsAt FOR UPDATE", [LocalTime::toDatabase($dayEnd), LocalTime::toDatabase($cursor)]);
            foreach ($closures as $closure) {
                $start = LocalTime::fromDatabase(Row::string($closure, 'startsAt'));
                if ($start > $cursor) {
                    $gaps[] = [$cursor, $start];
                }
                $cursor = max($cursor, LocalTime::fromDatabase(Row::string($closure, 'endsAt')));
            }
            if ($cursor < $dayEnd) {
                $gaps[] = [$cursor, $dayEnd];
            }
            if ($gaps === []) {
                return;
            }
            $groupId = Id::generate();
            $firstId = '';
            foreach ($gaps as [$start, $end]) {
                $id = Id::generate();
                $firstId = $firstId === '' ? $id : $firstId;
                Sql::run($pdo, "INSERT INTO availability_exception (id, groupId, type, startsAt, endsAt, label) VALUES (?, ?, 'UNAVAILABLE', ?, ?, ?)", [$id, $groupId, LocalTime::toDatabase($start), LocalTime::toDatabase($end), $label]);
            }
            Audit::write($pdo, 'ADMIN', 'admin', 'AVAILABILITY_EXCEPTION', $firstId, 'CREATED', $label, after: [
                'type' => 'UNAVAILABLE',
                'from' => LocalTime::toIso($gaps[0][0]),
                'to' => LocalTime::toIso($gaps[count($gaps) - 1][1]),
                'count' => 1,
            ]);
        });
    }

    public static function removeExceptionGroup(PDO $pdo, string $groupId): int
    {
        return Transaction::run($pdo, static function (PDO $pdo) use ($groupId): int {
            $rows = Sql::rows($pdo, 'SELECT id, type, startsAt, endsAt, label FROM availability_exception WHERE groupId = ? ORDER BY startsAt FOR UPDATE', [$groupId]);
            if ($rows === []) {
                throw new AdminException(AdminException::NOT_FOUND);
            }
            Sql::run($pdo, 'DELETE FROM availability_exception WHERE groupId = ?', [$groupId]);
            $first = $rows[0];
            $last = $rows[count($rows) - 1];
            Audit::write($pdo, 'ADMIN', 'admin', 'AVAILABILITY_EXCEPTION', Row::string($first, 'id'), 'DELETED', Row::nullableString($first, 'label'), before: [
                'type' => Row::string($first, 'type'),
                'from' => LocalTime::toIso(LocalTime::fromDatabase(Row::string($first, 'startsAt'))),
                'to' => LocalTime::toIso(LocalTime::fromDatabase(Row::string($last, 'endsAt'))),
                'count' => count($rows),
            ]);

            return count($rows);
        });
    }

    /**
     * Les exceptions autour d'un mois : la marge couvre une période de 180
     * jours qui commencerait ou finirait hors de la grille, pour que la liste
     * des périodes affiche ses vraies bornes.
     *
     * @return list<array{id: string, groupId: string, type: string, startsAt: string, endsAt: string, label: string|null}>
     */
    public static function exceptionsAround(PDO $pdo, string $firstDateKey, string $lastDateKey): array
    {
        $margin = self::MAX_EXCEPTION_RANGE_DAYS - 1;
        $start = LocalTime::localDayBounds(LocalTime::addLocalDays($firstDateKey, -$margin))['start'];
        $end = LocalTime::localDayBounds(LocalTime::addLocalDays($lastDateKey, $margin))['end'];

        return array_map(static fn (array $row): array => [
            'id' => Row::string($row, 'id'),
            'groupId' => Row::string($row, 'groupId'),
            'type' => Row::string($row, 'type'),
            'startsAt' => LocalTime::toIso(LocalTime::fromDatabase(Row::string($row, 'startsAt'))),
            'endsAt' => LocalTime::toIso(LocalTime::fromDatabase(Row::string($row, 'endsAt'))),
            'label' => Row::nullableString($row, 'label'),
        ], Sql::rows($pdo, 'SELECT id, groupId, type, startsAt, endsAt, label FROM availability_exception WHERE startsAt < ? AND endsAt > ? ORDER BY startsAt', [LocalTime::toDatabase($end), LocalTime::toDatabase($start)]));
    }

    /** @return list<array{id: string, dayOfWeek: int, startMinute: int, endMinute: int}> */
    public static function weekly(PDO $pdo): array
    {
        return array_map(static fn (array $row): array => [
            'id' => Row::string($row, 'id'),
            'dayOfWeek' => Row::int($row, 'dayOfWeek'),
            'startMinute' => Row::int($row, 'startMinute'),
            'endMinute' => Row::int($row, 'endMinute'),
        ], Sql::rows($pdo, 'SELECT id, dayOfWeek, startMinute, endMinute FROM weekly_availability ORDER BY dayOfWeek, startMinute'));
    }

    /** Le mois affiché par le calendrier : celui demandé, sinon le mois en cours. */
    public static function monthKey(?string $requested, DateTimeImmutable $now): string
    {
        if ($requested !== null && preg_match('/^\d{4}-\d{2}$/', $requested) === 1 && LocalTime::isDateKey($requested . '-01')) {
            return $requested;
        }

        return substr(LocalTime::localDateKey($now), 0, 7);
    }
}
