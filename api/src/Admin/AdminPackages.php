<?php

declare(strict_types=1);

namespace Arbeaute\Admin;

use Arbeaute\Audit\Audit;
use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Database\Transaction;
use Arbeaute\Packages\Milestones;
use Arbeaute\Packages\PackageRules;
use Arbeaute\Reservation\LocalTime;
use Arbeaute\Support\Id;
use DateTimeImmutable;
use PDO;

/**
 * Port des actions d'administration des forfaits vendus de
 * `lib/actions/packages.ts` : ouvrir un forfait à une personne, trancher une
 * séance annulée ou manquée, rattacher ou détacher des rendez-vous, changer
 * la modalité de paiement, prolonger, annuler.
 *
 * Une annulation ou une absence ne change jamais le solde sans le choix
 * d'Arzu : la séance attend en `DECISION_REQUIRED`.
 */
final class AdminPackages
{
    /** Les forfaits qu'on peut ouvrir : tous leurs soins réservables en ligne. */
    private const string OFFERABLE = 'p.isArchived = 0
        AND EXISTS (SELECT 1 FROM package_service ps WHERE ps.packageId = p.id)
        AND NOT EXISTS (
            SELECT 1 FROM package_service ps
              JOIN service s ON s.id = ps.serviceId
              LEFT JOIN service_category c ON c.id = s.categoryId
             WHERE ps.packageId = p.id
               AND (s.isArchived = 1 OR s.isBookable = 0 OR s.isVisible = 0 OR c.id IS NULL OR c.isActive = 0))';

    /** @return list<array{id: string, name: string}> */
    public static function offerable(PDO $pdo): array
    {
        return array_map(static fn (array $row): array => ['id' => Row::string($row, 'id'), 'name' => Row::string($row, 'name')], Sql::rows($pdo, 'SELECT p.id, p.name FROM package p WHERE ' . self::OFFERABLE . ' ORDER BY p.sortOrder'));
    }

    /** @return list<array<string, mixed>> Les forfaits d'une personne, du plus récent au plus ancien. */
    public static function forCustomer(PDO $pdo, string $customerId): array
    {
        return array_map(static fn (array $row): array => [
            'id' => Row::string($row, 'id'),
            'packageNameSnapshot' => Row::string($row, 'packageNameSnapshot'),
            'sessionCountSnapshot' => Row::int($row, 'sessionCountSnapshot'),
            'usedSessions' => Row::int($row, 'usedSessions'),
        ], Sql::rows($pdo, "SELECT cp.id, cp.packageNameSnapshot, cp.sessionCountSnapshot,
                (SELECT COUNT(*) FROM package_session s WHERE s.customerPackageId = cp.id AND s.creditState <> 'RETURNED') AS usedSessions
              FROM customer_package cp WHERE cp.customerId = ? ORDER BY cp.createdAt DESC, cp.id", [$customerId]));
    }

    public static function open(PDO $pdo, string $customerId, string $packageId, int $installmentCount): string
    {
        if (!PackageRules::isInstallmentCount($installmentCount)) {
            throw new AdminException('INVALID');
        }

        return Transaction::run($pdo, static function (PDO $pdo) use ($customerId, $packageId, $installmentCount): string {
            $package = Sql::rows($pdo, 'SELECT p.* FROM package p WHERE p.id = ? AND ' . self::OFFERABLE, [$packageId])[0] ?? throw new AdminException(AdminException::NOT_FOUND);
            if (Sql::int($pdo, 'SELECT COUNT(*) FROM customer WHERE id = ? AND anonymizedAt IS NULL', [$customerId]) === 0) {
                throw new AdminException(AdminException::NOT_FOUND);
            }
            $id = Id::generate();
            Sql::run(
                $pdo,
                'INSERT INTO customer_package (id, packageId, customerId, packageNameSnapshot, packagePriceCents, sessionCountSnapshot, validityMonthsSnapshot, installmentCount) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$id, $packageId, $customerId, Row::string($package, 'name'), Row::int($package, 'priceCents'), Row::int($package, 'sessionCount'), Row::int($package, 'validityMonths'), $installmentCount],
            );
            Sql::run($pdo, 'INSERT INTO customer_package_service (customerPackageId, serviceId) SELECT ?, serviceId FROM package_service WHERE packageId = ?', [$id, $packageId]);
            Audit::write($pdo, 'ADMIN', 'admin', 'CUSTOMER_PACKAGE', $id, 'CREATED', Row::string($package, 'name'), after: ['packageId' => $packageId, 'customerId' => $customerId, 'installmentCount' => $installmentCount]);

            return $id;
        });
    }

    /**
     * Le forfait vendu, ses séances et les rendez-vous qu'on peut encore y rattacher.
     *
     * @return array<string, mixed>|null
     */
    public static function detail(PDO $pdo, string $id, DateTimeImmutable $now): ?array
    {
        $item = Sql::rows($pdo, 'SELECT * FROM customer_package WHERE id = ?', [$id])[0] ?? null;
        if ($item === null) {
            return null;
        }
        $sessions = Sql::rows($pdo, 'SELECT ps.id, ps.creditState, a.id AS appointmentId, a.serviceNameSnapshot, a.startsAt, a.status
              FROM package_session ps JOIN appointment a ON a.id = ps.appointmentId
             WHERE ps.customerPackageId = ? ORDER BY a.startsAt', [$id]);
        $expiry = self::expiry($item);
        $nowDb = LocalTime::toDatabase($now);
        $candidates = Sql::rows(
            $pdo,
            "SELECT a.id, a.serviceNameSnapshot, a.startsAt FROM appointment a
              WHERE a.customerId = ? AND a.status = 'CONFIRMED' AND a.startsAt > ?" . ($expiry === null ? '' : ' AND a.startsAt <= ?') . '
                AND a.serviceId IN (SELECT serviceId FROM customer_package_service WHERE customerPackageId = ?)
                AND NOT EXISTS (SELECT 1 FROM package_session ps WHERE ps.appointmentId = a.id)
              ORDER BY a.startsAt LIMIT 20',
            $expiry === null ? [Row::string($item, 'customerId'), $nowDb, $id] : [Row::string($item, 'customerId'), $nowDb, LocalTime::toDatabase($expiry), $id],
        );

        return [
            'id' => $id,
            'customerId' => Row::string($item, 'customerId'),
            'packageNameSnapshot' => Row::string($item, 'packageNameSnapshot'),
            'packagePriceCents' => Row::int($item, 'packagePriceCents'),
            'sessionCountSnapshot' => Row::int($item, 'sessionCountSnapshot'),
            'installmentCount' => Row::int($item, 'installmentCount'),
            'status' => Row::string($item, 'status'),
            'expiresAt' => $expiry === null ? null : LocalTime::toIso($expiry),
            'sessions' => array_map(static fn (array $row): array => [
                'id' => Row::string($row, 'id'),
                'creditState' => Row::string($row, 'creditState'),
                'appointment' => [
                    'id' => Row::string($row, 'appointmentId'),
                    'serviceNameSnapshot' => Row::string($row, 'serviceNameSnapshot'),
                    'startsAt' => LocalTime::toIso(LocalTime::fromDatabase(Row::string($row, 'startsAt'))),
                    'status' => Row::string($row, 'status'),
                ],
            ], $sessions),
            'candidates' => array_map(static fn (array $row): array => [
                'id' => Row::string($row, 'id'),
                'serviceNameSnapshot' => Row::string($row, 'serviceNameSnapshot'),
                'startsAt' => LocalTime::toIso(LocalTime::fromDatabase(Row::string($row, 'startsAt'))),
            ], $candidates),
        ];
    }

    /** @return list<array<string, mixed>> Les séances annulées ou manquées qui attendent un choix. */
    public static function pendingDecisions(PDO $pdo): array
    {
        return array_map(static fn (array $row): array => [
            'id' => Row::string($row, 'id'),
            'customerPackageId' => Row::string($row, 'customerPackageId'),
            'packageNameSnapshot' => Row::string($row, 'packageNameSnapshot'),
            'customerFirstName' => Row::nullableString($row, 'firstName'),
            'customerLastName' => Row::string($row, 'lastName'),
            'serviceNameSnapshot' => Row::string($row, 'serviceNameSnapshot'),
            'startsAt' => LocalTime::toIso(LocalTime::fromDatabase(Row::string($row, 'startsAt'))),
        ], Sql::rows($pdo, "SELECT ps.id, ps.customerPackageId, cp.packageNameSnapshot, c.firstName, c.lastName, a.serviceNameSnapshot, a.startsAt
              FROM package_session ps
              JOIN customer_package cp ON cp.id = ps.customerPackageId
              JOIN customer c ON c.id = cp.customerId
              JOIN appointment a ON a.id = ps.appointmentId
             WHERE ps.creditState = 'DECISION_REQUIRED' ORDER BY a.startsAt DESC"));
    }

    public static function decideCredit(PDO $pdo, string $sessionId, string $decision): void
    {
        if (!in_array($decision, ['COUNTED', 'RETURNED'], true)) {
            throw new AdminException('INVALID');
        }
        Transaction::run($pdo, static function (PDO $pdo) use ($sessionId, $decision): void {
            $session = self::session($pdo, $sessionId);
            if (Row::string($session, 'creditState') !== 'DECISION_REQUIRED') {
                throw new AdminException(AdminException::CHANGED);
            }
            Sql::run($pdo, 'UPDATE package_session SET creditState = ? WHERE id = ?', [$decision, $sessionId]);
            Milestones::sync($pdo, Row::string($session, 'customerPackageId'));
            Audit::write($pdo, 'ADMIN', 'admin', 'CUSTOMER_PACKAGE', Row::string($session, 'customerPackageId'), 'UPDATED', Row::string($session, 'packageNameSnapshot'),
                ['creditState' => 'DECISION_REQUIRED'],
                ['creditState' => $decision, 'appointmentId' => Row::string($session, 'appointmentId')],
            );
        });
    }

    /** Un rendez-vous à venir quitte le forfait et redevient un rendez-vous ordinaire. */
    public static function detach(PDO $pdo, string $sessionId, DateTimeImmutable $now): void
    {
        Transaction::run($pdo, static function (PDO $pdo) use ($sessionId, $now): void {
            $session = self::session($pdo, $sessionId);
            if (Row::string($session, 'status') !== 'CONFIRMED' || LocalTime::fromDatabase(Row::string($session, 'startsAt')) <= $now) {
                throw new AdminException(AdminException::CHANGED);
            }
            Sql::run($pdo, 'DELETE FROM package_session WHERE id = ?', [$sessionId]);
            Milestones::sync($pdo, Row::string($session, 'customerPackageId'));
            Audit::write($pdo, 'ADMIN', 'admin', 'CUSTOMER_PACKAGE', Row::string($session, 'customerPackageId'), 'UPDATED', Row::string($session, 'packageNameSnapshot'),
                ['appointmentId' => Row::string($session, 'appointmentId')],
                ['sessionDetached' => true],
            );
        });
    }

    public static function setInstallments(PDO $pdo, string $id, int $installmentCount): void
    {
        if (!PackageRules::isInstallmentCount($installmentCount)) {
            throw new AdminException('INVALID');
        }
        Transaction::run($pdo, static function (PDO $pdo) use ($id, $installmentCount): void {
            $item = self::item($pdo, $id);
            Sql::run($pdo, 'UPDATE customer_package SET installmentCount = ? WHERE id = ?', [$installmentCount, $id]);
            Audit::write($pdo, 'ADMIN', 'admin', 'CUSTOMER_PACKAGE', $id, 'UPDATED', Row::string($item, 'packageNameSnapshot'),
                ['installmentCount' => Row::int($item, 'installmentCount')],
                ['installmentCount' => $installmentCount],
            );
        });
    }

    /** Ferme le forfait, sans rendez-vous à venir ni séance à trancher. */
    public static function cancel(PDO $pdo, string $id, DateTimeImmutable $now): void
    {
        Transaction::run($pdo, static function (PDO $pdo) use ($id, $now): void {
            $item = self::item($pdo, $id);
            $blocking = Sql::int($pdo, "SELECT COUNT(*) FROM package_session ps JOIN appointment a ON a.id = ps.appointmentId
                 WHERE ps.customerPackageId = ? AND (ps.creditState = 'DECISION_REQUIRED' OR (a.status = 'CONFIRMED' AND a.startsAt > ?))", [$id, LocalTime::toDatabase($now)]);
            if (Row::string($item, 'status') !== 'ACTIVE' || $blocking > 0) {
                throw new AdminException(AdminException::CHANGED);
            }
            Sql::run($pdo, "UPDATE customer_package SET status = 'CANCELLED', cancelledAt = ? WHERE id = ?", [LocalTime::toDatabase($now), $id]);
            Audit::write($pdo, 'ADMIN', 'admin', 'CUSTOMER_PACKAGE', $id, 'CANCELLED', Row::string($item, 'packageNameSnapshot'), ['status' => 'ACTIVE'], ['status' => 'CANCELLED']);
        });
    }

    /** Repousse l'échéance à la fin du jour choisi, qui doit la prolonger. */
    public static function extend(PDO $pdo, string $id, string $dateKey): void
    {
        if (!LocalTime::isDateKey($dateKey)) {
            throw new AdminException('INVALID');
        }
        Transaction::run($pdo, static function (PDO $pdo) use ($id, $dateKey): void {
            $item = self::item($pdo, $id);
            $current = self::expiry($item);
            $override = LocalTime::localDayBounds($dateKey)['end']->modify('-1 millisecond');
            if (Row::string($item, 'status') !== 'ACTIVE' || $current === null || $override <= $current) {
                throw new AdminException('INVALID');
            }
            Sql::run($pdo, 'UPDATE customer_package SET expiresAtOverride = ? WHERE id = ?', [LocalTime::toDatabase($override), $id]);
            Audit::write($pdo, 'ADMIN', 'admin', 'CUSTOMER_PACKAGE', $id, 'UPDATED', Row::string($item, 'packageNameSnapshot'),
                ['expiresAt' => LocalTime::toIso($current)],
                ['expiresAt' => LocalTime::toIso($override)],
            );
        });
    }

    /**
     * Rattache des rendez-vous déjà pris : même personne, soins prévus, à
     * venir, dans la validité et le solde. Les triggers de `package_session`
     * refont ce contrôle en dernier recours.
     *
     * @param list<string> $appointmentIds
     */
    public static function attach(PDO $pdo, string $id, array $appointmentIds, DateTimeImmutable $now): void
    {
        $appointmentIds = array_values(array_unique($appointmentIds));
        if ($appointmentIds === []) {
            throw new AdminException('INVALID');
        }
        Transaction::run($pdo, static function (PDO $pdo) use ($id, $appointmentIds, $now): void {
            $item = self::item($pdo, $id);
            $appointments = Sql::rows(
                $pdo,
                'SELECT id, customerId, serviceId, status, startsAt FROM appointment WHERE id IN (' . implode(', ', array_fill(0, count($appointmentIds), '?')) . ') ORDER BY startsAt',
                $appointmentIds,
            );
            $used = Sql::int($pdo, "SELECT COUNT(*) FROM package_session WHERE customerPackageId = ? AND creditState <> 'RETURNED'", [$id]);
            if (count($appointments) !== count($appointmentIds) || Row::string($item, 'status') !== 'ACTIVE' || $used + count($appointments) > Row::int($item, 'sessionCountSnapshot')) {
                throw new AdminException('INVALID');
            }
            $validity = Row::nullableString($item, 'validityStartsAt');
            $first = LocalTime::fromDatabase(Row::string($appointments[0], 'startsAt'));
            $start = $validity === null ? $first : min(LocalTime::fromDatabase($validity), $first);
            $override = Row::nullableString($item, 'expiresAtOverride');
            $expiry = PackageRules::expiry($start, Row::int($item, 'validityMonthsSnapshot'), $override === null ? null : LocalTime::fromDatabase($override));
            foreach ($appointments as $appointment) {
                $startsAt = LocalTime::fromDatabase(Row::string($appointment, 'startsAt'));
                $allowed = Sql::int($pdo, 'SELECT COUNT(*) FROM customer_package_service WHERE customerPackageId = ? AND serviceId = ?', [$id, Row::string($appointment, 'serviceId')]) > 0;
                if (Row::nullableString($appointment, 'customerId') !== Row::string($item, 'customerId') || Row::string($appointment, 'status') !== 'CONFIRMED'
                    || $startsAt <= $now || !$allowed || ($expiry !== null && $startsAt > $expiry)) {
                    throw new AdminException('INVALID');
                }
                Sql::run($pdo, 'INSERT INTO package_session (id, customerPackageId, appointmentId) VALUES (?, ?, ?)', [Id::generate(), $id, Row::string($appointment, 'id')]);
            }
            Milestones::sync($pdo, $id);
            Audit::write($pdo, 'ADMIN', 'admin', 'CUSTOMER_PACKAGE', $id, 'UPDATED', Row::string($item, 'packageNameSnapshot'), after: [
                'appointmentIds' => implode(',', array_map(static fn (array $a): string => Row::string($a, 'id'), $appointments)),
                'sessionsAttached' => count($appointments),
            ]);
        });
    }

    /** @return array<string, mixed> */
    private static function item(PDO $pdo, string $id): array
    {
        return Sql::rows($pdo, 'SELECT * FROM customer_package WHERE id = ? FOR UPDATE', [$id])[0] ?? throw new AdminException(AdminException::NOT_FOUND);
    }

    /** @return array<string, mixed> */
    private static function session(PDO $pdo, string $sessionId): array
    {
        return Sql::rows($pdo, 'SELECT ps.customerPackageId, ps.creditState, ps.appointmentId, cp.packageNameSnapshot, a.status, a.startsAt
              FROM package_session ps
              JOIN customer_package cp ON cp.id = ps.customerPackageId
              JOIN appointment a ON a.id = ps.appointmentId
             WHERE ps.id = ? FOR UPDATE', [$sessionId])[0] ?? throw new AdminException(AdminException::NOT_FOUND);
    }

    /** @param array<string, mixed> $item */
    private static function expiry(array $item): ?DateTimeImmutable
    {
        $validity = Row::nullableString($item, 'validityStartsAt');
        $override = Row::nullableString($item, 'expiresAtOverride');

        return PackageRules::expiry($validity === null ? null : LocalTime::fromDatabase($validity), Row::int($item, 'validityMonthsSnapshot'), $override === null ? null : LocalTime::fromDatabase($override));
    }
}
