<?php

declare(strict_types=1);

namespace Arbeaute\Packages;

use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Reservation\LocalTime;
use PDO;
use RuntimeException;

/**
 * Port de `lib/packages/milestones.ts`. Le premier crédit réservé lance la
 * validité ; le premier crédit définitivement compté porte le prix. Une séance
 * « à traiter » borne donc le contrat sans reconnaître le montant.
 */
final class Milestones
{
    public static function sync(PDO $pdo, string $customerPackageId): void
    {
        $package = Sql::rows($pdo, 'SELECT validityMonthsSnapshot, expiresAtOverride FROM customer_package WHERE id = ? FOR UPDATE', [$customerPackageId])[0]
            ?? throw new RuntimeException('Forfait introuvable.');
        $sessions = Sql::rows(
            $pdo,
            "SELECT ps.appointmentId, ps.creditState, a.startsAt
               FROM package_session ps JOIN appointment a ON a.id = ps.appointmentId
              WHERE ps.customerPackageId = ? AND ps.creditState <> 'RETURNED'
              ORDER BY a.startsAt",
            [$customerPackageId],
        );

        $first = $sessions[0] ?? null;
        $last = $sessions === [] ? null : $sessions[count($sessions) - 1];
        $firstCounted = null;
        foreach ($sessions as $session) {
            if (Row::string($session, 'creditState') === 'COUNTED') {
                $firstCounted = $session;
                break;
            }
        }

        $override = Row::nullableString($package, 'expiresAtOverride');
        $firstStart = $first === null ? null : LocalTime::fromDatabase(Row::string($first, 'startsAt'));
        $expiry = PackageRules::expiry($firstStart, Row::int($package, 'validityMonthsSnapshot'), $override === null ? null : LocalTime::fromDatabase($override));
        if ($expiry !== null && $last !== null && LocalTime::fromDatabase(Row::string($last, 'startsAt')) > $expiry) {
            throw new RuntimeException('PACKAGE_SESSION_OUTSIDE_VALIDITY');
        }

        Sql::run($pdo, 'UPDATE customer_package SET revenueAppointmentId = ?, validityStartsAt = ? WHERE id = ?', [
            $firstCounted === null ? null : Row::string($firstCounted, 'appointmentId'),
            $firstStart === null ? null : LocalTime::toDatabase($firstStart),
            $customerPackageId,
        ]);
    }

    /**
     * Le dernier jour où déplacer ces séances, pour chaque forfait en cause. La
     * validité se compte depuis les autres séances : seule, une séance fixe
     * elle-même le début, et rien ne la borne.
     *
     * @param non-empty-list<string> $appointmentIds déplacés ensemble
     * @return list<string> clés de date
     */
    public static function lastDays(PDO $pdo, array $appointmentIds): array
    {
        $marks = implode(', ', array_fill(0, count($appointmentIds), '?'));
        $packages = Sql::rows(
            $pdo,
            "SELECT cp.validityMonthsSnapshot, cp.expiresAtOverride,
                    (SELECT MIN(a.startsAt) FROM package_session other JOIN appointment a ON a.id = other.appointmentId
                      WHERE other.customerPackageId = cp.id AND other.creditState <> 'RETURNED' AND other.appointmentId NOT IN ({$marks})) AS othersStartAt
               FROM customer_package cp
              WHERE cp.id IN (SELECT customerPackageId FROM package_session WHERE appointmentId IN ({$marks}))",
            [...$appointmentIds, ...$appointmentIds],
        );
        $days = [];
        foreach ($packages as $package) {
            $start = Row::nullableString($package, 'othersStartAt');
            $override = Row::nullableString($package, 'expiresAtOverride');
            $expiry = PackageRules::expiry($start === null ? null : LocalTime::fromDatabase($start), Row::int($package, 'validityMonthsSnapshot'), $override === null ? null : LocalTime::fromDatabase($override));
            if ($expiry !== null) {
                $days[] = LocalTime::localDateKey($expiry);
            }
        }

        return $days;
    }

    /** Recalcule les jalons du forfait auquel ce rendez-vous est rattaché, s'il y en a un. */
    public static function syncForAppointment(PDO $pdo, string $appointmentId): void
    {
        $session = Sql::rows($pdo, 'SELECT customerPackageId FROM package_session WHERE appointmentId = ?', [$appointmentId])[0] ?? null;
        if ($session !== null) {
            self::sync($pdo, Row::string($session, 'customerPackageId'));
        }
    }
}
