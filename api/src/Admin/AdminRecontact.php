<?php

declare(strict_types=1);

namespace Arbeaute\Admin;

use Arbeaute\Audit\Audit;
use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Database\Transaction;
use Arbeaute\Packages\PackageRules;
use Arbeaute\Reservation\LocalTime;
use Arbeaute\Support\French;
use DateTimeImmutable;
use PDO;

/**
 * « Clients à recontacter » : qui n'est pas revenu, et quel forfait se termine
 * avec des séances encore à prendre. Rien n'est envoyé : Arzu appelle.
 */
final class AdminRecontact
{
    public const int AWAY_MONTHS = 3;
    public const int PACKAGE_MONTHS = 2;
    private const int LIMIT = 100;

    /**
     * Dernière venue il y a plus de trois mois et rien de prévu, les absences les
     * plus récentes d'abord : ce sont les plus faciles à faire revenir.
     *
     * @return list<array{id: string, name: string, phone: string, lastVisitAt: string, visitCount: int, serviceLabel: string}>
     */
    public static function away(PDO $pdo, DateTimeImmutable $now): array
    {
        $before = LocalTime::toDatabase(LocalTime::addMonths($now, -self::AWAY_MONTHS));

        return array_map(static fn (array $row): array => [
            'id' => Row::string($row, 'id'),
            'name' => self::name($row),
            'phone' => Row::string($row, 'phone'),
            'lastVisitAt' => self::iso($row, 'lastStartsAt'),
            'visitCount' => Row::int($row, 'visitCount'),
            'serviceLabel' => French::serviceLabel(Row::string($row, 'serviceNameSnapshot'), Row::nullableString($row, 'categoryName')),
        ], Sql::rows(
            $pdo,
            "SELECT c.id, c.firstName, c.lastName, c.phone, v.lastStartsAt, v.visitCount, a.serviceNameSnapshot, sc.name AS categoryName
               FROM (SELECT customerId, MAX(startsAt) AS lastStartsAt, COUNT(DISTINCT COALESCE(visitId, id)) AS visitCount
                       FROM appointment WHERE customerId IS NOT NULL AND status IN ('CONFIRMED', 'COMPLETED')
                      GROUP BY customerId HAVING MAX(startsAt) <= ?) v
               JOIN customer c ON c.id = v.customerId
               JOIN appointment a ON a.id = (SELECT l.id FROM appointment l WHERE l.customerId = v.customerId AND l.startsAt = v.lastStartsAt AND l.status IN ('CONFIRMED', 'COMPLETED') ORDER BY l.id LIMIT 1)
               JOIN service s ON s.id = a.serviceId
               LEFT JOIN service_category sc ON sc.id = s.categoryId
              WHERE c.anonymizedAt IS NULL AND (c.recontactedAt IS NULL OR c.recontactedAt <= ?)
              ORDER BY v.lastStartsAt DESC, c.id LIMIT " . self::LIMIT,
            [$before, $before],
        ));
    }

    /**
     * Les forfaits qui finissent dans les deux mois avec des séances jamais
     * prises, le plus pressé d'abord.
     *
     * @return list<array{customerId: string, name: string, phone: string, customerPackageId: string, packageName: string, remaining: int, expiresAt: string}>
     */
    public static function endingPackages(PDO $pdo, DateTimeImmutable $now): array
    {
        $limit = LocalTime::addMonths($now, self::PACKAGE_MONTHS);
        $items = [];
        foreach (Sql::rows($pdo, "SELECT cp.id AS customerPackageId, cp.packageNameSnapshot, cp.sessionCountSnapshot, cp.validityStartsAt, cp.validityMonthsSnapshot, cp.expiresAtOverride,
                    c.id, c.firstName, c.lastName, c.phone, c.recontactedAt,
                    (SELECT COUNT(*) FROM package_session ps WHERE ps.customerPackageId = cp.id AND ps.creditState <> 'RETURNED') AS used
               FROM customer_package cp JOIN customer c ON c.id = cp.customerId
              WHERE cp.status = 'ACTIVE' AND c.anonymizedAt IS NULL") as $row) {
            $start = Row::nullableString($row, 'validityStartsAt');
            $override = Row::nullableString($row, 'expiresAtOverride');
            $expiry = PackageRules::expiry($start === null ? null : LocalTime::fromDatabase($start), Row::int($row, 'validityMonthsSnapshot'), $override === null ? null : LocalTime::fromDatabase($override));
            $remaining = Row::int($row, 'sessionCountSnapshot') - Row::int($row, 'used');
            $contacted = Row::nullableString($row, 'recontactedAt');
            // Un appel d'avant l'entrée dans la liste ne parlait pas de cette fin.
            if ($expiry === null || $expiry <= $now || $expiry > $limit || $remaining <= 0
                || ($contacted !== null && LocalTime::fromDatabase($contacted) >= LocalTime::addMonths($expiry, -self::PACKAGE_MONTHS))) {
                continue;
            }
            $items[] = [
                'customerId' => Row::string($row, 'id'),
                'name' => self::name($row),
                'phone' => Row::string($row, 'phone'),
                'customerPackageId' => Row::string($row, 'customerPackageId'),
                'packageName' => Row::string($row, 'packageNameSnapshot'),
                'remaining' => $remaining,
                'expiresAt' => LocalTime::toIso($expiry),
            ];
        }
        usort($items, static fn (array $a, array $b): int => [$a['expiresAt'], $a['customerPackageId']] <=> [$b['expiresAt'], $b['customerPackageId']]);

        return $items;
    }

    /** Noté, la personne quitte les listes ; `false` revient en arrière. */
    public static function mark(PDO $pdo, string $customerId, bool $done, DateTimeImmutable $now): void
    {
        Transaction::run($pdo, static function (PDO $pdo) use ($customerId, $done, $now): void {
            if (Sql::int($pdo, 'SELECT COUNT(*) FROM customer WHERE id = ? AND anonymizedAt IS NULL', [$customerId]) === 0) {
                throw new AdminException(AdminException::NOT_FOUND);
            }
            Sql::run($pdo, 'UPDATE customer SET recontactedAt = ? WHERE id = ?', [$done ? LocalTime::toDatabase($now) : null, $customerId]);
            Audit::write($pdo, 'ADMIN', 'admin', 'CUSTOMER', $customerId, 'UPDATED', after: ['recontacted' => $done]);
        });
    }

    /** @param array<string, mixed> $row */
    private static function name(array $row): string
    {
        return trim(Row::nullableString($row, 'firstName') . ' ' . Row::string($row, 'lastName'));
    }

    /** @param array<string, mixed> $row */
    private static function iso(array $row, string $column): string
    {
        return LocalTime::toIso(LocalTime::fromDatabase(Row::string($row, $column)));
    }
}
