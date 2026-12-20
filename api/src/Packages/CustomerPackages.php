<?php

declare(strict_types=1);

namespace Arbeaute\Packages;

use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Reservation\LocalTime;
use DateTimeImmutable;
use PDO;

/** Port de `lib/packages/customer-packages.ts`. */
final class CustomerPackages
{
    /**
     * Les forfaits que la personne connectée peut encore utiliser en ligne :
     * actifs, non échus, avec un crédit et au moins un soin réservable.
     *
     * @phpstan-impure
     * @return list<array{id: string, name: string, priceCents: int, sessionCount: int, installmentCount: int, remainingCredits: int, pendingDecisions: int, expiresAt: ?string, services: list<array{id: string, name: string, durationMinutes: int, categoryName: string}>}>
     */
    public static function bookable(PDO $pdo, string $customerId, DateTimeImmutable $now): array
    {
        $packages = Sql::rows(
            $pdo,
            "SELECT id, packageNameSnapshot, packagePriceCents, sessionCountSnapshot, installmentCount, validityMonthsSnapshot, validityStartsAt, expiresAtOverride
               FROM customer_package WHERE customerId = ? AND status = 'ACTIVE' ORDER BY createdAt DESC",
            [$customerId],
        );

        $result = [];
        foreach ($packages as $package) {
            $id = Row::string($package, 'id');
            $states = array_map(
                static fn (array $row): string => Row::string($row, 'creditState'),
                Sql::rows($pdo, 'SELECT creditState FROM package_session WHERE customerPackageId = ?', [$id]),
            );
            $credits = PackageRules::creditSummary(Row::int($package, 'sessionCountSnapshot'), $states);
            $startsAt = Row::nullableString($package, 'validityStartsAt');
            $override = Row::nullableString($package, 'expiresAtOverride');
            $expiry = PackageRules::expiry(
                $startsAt === null ? null : LocalTime::fromDatabase($startsAt),
                Row::int($package, 'validityMonthsSnapshot'),
                $override === null ? null : LocalTime::fromDatabase($override),
            );
            $services = array_map(
                static fn (array $row): array => [
                    'id' => Row::string($row, 'id'),
                    'name' => Row::string($row, 'name'),
                    'durationMinutes' => Row::int($row, 'durationMinutes'),
                    'categoryName' => Row::nullableString($row, 'categoryName') ?? '',
                ],
                Sql::rows(
                    $pdo,
                    'SELECT s.id, s.name, s.durationMinutes, c.name AS categoryName
                       FROM customer_package_service cps
                       JOIN service s ON s.id = cps.serviceId
                       JOIN service_category c ON c.id = s.categoryId
                      WHERE cps.customerPackageId = ? AND s.isArchived = 0 AND s.isBookable = 1 AND s.isVisible = 1 AND c.isActive = 1
                      ORDER BY s.name',
                    [$id],
                ),
            );

            if ($credits['remaining'] < 1 || ($expiry !== null && $expiry < $now) || $services === []) {
                continue;
            }

            $result[] = [
                'id' => $id,
                'name' => Row::string($package, 'packageNameSnapshot'),
                'priceCents' => Row::int($package, 'packagePriceCents'),
                'sessionCount' => Row::int($package, 'sessionCountSnapshot'),
                'installmentCount' => Row::int($package, 'installmentCount'),
                'remainingCredits' => $credits['remaining'],
                'pendingDecisions' => $credits['decisions'],
                'expiresAt' => $expiry === null ? null : LocalTime::toIso($expiry),
                'services' => $services,
            ];
        }

        return $result;
    }
}
