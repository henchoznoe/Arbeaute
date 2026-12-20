<?php

declare(strict_types=1);

namespace Arbeaute\Catalog;

use Arbeaute\Admin\AdminException;
use Arbeaute\Audit\Audit;
use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Database\Transaction;
use Arbeaute\Support\Id;
use PDO;

/**
 * Port de la partie catalogue de `lib/actions/packages.ts` : les offres de
 * plusieurs séances proposées sur le site. Les forfaits vendus, eux, vivent
 * dans `Admin\AdminPackages`.
 */
final class AdminPackageOffers
{
    /** Ce qu'une personne peut réserver en ligne : condition de tout soin de forfait. */
    private const string USABLE_SERVICE = 's.isArchived = 0 AND s.isBookable = 1 AND s.isVisible = 1 AND c.isActive = 1';

    /** @return list<array<string, mixed>> */
    public static function list(PDO $pdo): array
    {
        return array_map(static fn (array $row): array => [
            'id' => Row::string($row, 'id'),
            'name' => Row::string($row, 'name'),
            'sessionCount' => Row::int($row, 'sessionCount'),
            'priceCents' => Row::int($row, 'priceCents'),
            'isVisible' => Row::bool($row, 'isVisible'),
            'isArchived' => Row::bool($row, 'isArchived'),
            'openedCount' => Row::int($row, 'openedCount'),
        ], Sql::rows($pdo, 'SELECT p.id, p.name, p.sessionCount, p.priceCents, p.isVisible, p.isArchived,
            (SELECT COUNT(*) FROM customer_package cp WHERE cp.packageId = p.id) AS openedCount
            FROM package p ORDER BY p.sortOrder, p.name'));
    }

    /** @return array<string, mixed>|null */
    public static function detail(PDO $pdo, string $id): ?array
    {
        $row = Sql::rows($pdo, 'SELECT id, name, description, priceCents, sessionCount, validityMonths, imageUrl, isVisible, isArchived FROM package WHERE id = ?', [$id])[0] ?? null;
        if ($row === null) {
            return null;
        }

        return [
            'id' => Row::string($row, 'id'),
            'name' => Row::string($row, 'name'),
            'description' => Row::nullableString($row, 'description'),
            'priceCents' => Row::int($row, 'priceCents'),
            'sessionCount' => Row::int($row, 'sessionCount'),
            'validityMonths' => Row::int($row, 'validityMonths'),
            'imageUrl' => Row::nullableString($row, 'imageUrl'),
            'isVisible' => Row::bool($row, 'isVisible'),
            'isArchived' => Row::bool($row, 'isArchived'),
            'serviceIds' => array_map(static fn (array $service): string => Row::string($service, 'serviceId'), Sql::rows($pdo, 'SELECT serviceId FROM package_service WHERE packageId = ? ORDER BY sortOrder', [$id])),
        ];
    }

    /** @return list<array{id: string, name: string, categoryName: ?string}> */
    public static function serviceOptions(PDO $pdo): array
    {
        return array_map(static fn (array $row): array => [
            'id' => Row::string($row, 'id'),
            'name' => Row::string($row, 'name'),
            'categoryName' => Row::nullableString($row, 'categoryName'),
        ], Sql::rows($pdo, 'SELECT s.id, s.name, c.name AS categoryName FROM service s JOIN service_category c ON c.id = s.categoryId WHERE ' . self::USABLE_SERVICE . ' ORDER BY c.sortOrder, s.sortOrder, s.name'));
    }

    /**
     * @param array{name: string, description: ?string, priceCents: int, sessionCount: int, validityMonths: int, isVisible: bool} $values
     * @param list<string> $serviceIds
     */
    public static function save(PDO $pdo, ?string $id, array $values, array $serviceIds): string
    {
        $serviceIds = array_values(array_unique($serviceIds));
        if ($serviceIds === []) {
            throw new AdminException('invalid');
        }

        return Transaction::run($pdo, static function (PDO $pdo) use ($id, $values, $serviceIds): string {
            $placeholders = implode(', ', array_fill(0, count($serviceIds), '?'));
            $usable = Sql::int($pdo, "SELECT COUNT(*) FROM service s JOIN service_category c ON c.id = s.categoryId WHERE s.id IN ({$placeholders}) AND " . self::USABLE_SERVICE, $serviceIds);
            if ($usable !== count($serviceIds)) {
                throw new AdminException('service-not-bookable');
            }
            $fields = [$values['name'], $values['description'], $values['priceCents'], $values['sessionCount'], $values['validityMonths'], $values['isVisible'] ? 1 : 0];
            $after = [
                'name' => $values['name'],
                'priceCents' => $values['priceCents'],
                'sessionCount' => $values['sessionCount'],
                'validityMonths' => $values['validityMonths'],
                'isVisible' => $values['isVisible'],
                'serviceIds' => implode(',', $serviceIds),
            ];
            if ($id === null) {
                $id = Id::generate();
                $slug = AdminCatalog::uniqueSlug($pdo, 'package', $values['name'], 'forfait');
                $order = Sql::int($pdo, 'SELECT COALESCE(MAX(sortOrder), -1) + 1 FROM package');
                Sql::run($pdo, 'INSERT INTO package (id, slug, sortOrder, name, description, priceCents, sessionCount, validityMonths, isVisible) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [$id, $slug, $order, ...$fields]);
                Audit::write($pdo, 'ADMIN', 'admin', 'PACKAGE', $id, 'CREATED', $values['name'], after: $after);
            } else {
                $before = Sql::rows($pdo, 'SELECT name, priceCents, sessionCount FROM package WHERE id = ? FOR UPDATE', [$id])[0] ?? throw new AdminException(AdminException::NOT_FOUND);
                $beforeServices = array_map(static fn (array $row): string => Row::string($row, 'serviceId'), Sql::rows($pdo, 'SELECT serviceId FROM package_service WHERE packageId = ? ORDER BY sortOrder', [$id]));
                Sql::run($pdo, 'UPDATE package SET name = ?, description = ?, priceCents = ?, sessionCount = ?, validityMonths = ?, isVisible = ? WHERE id = ?', [...$fields, $id]);
                Sql::run($pdo, 'DELETE FROM package_service WHERE packageId = ?', [$id]);
                Audit::write($pdo, 'ADMIN', 'admin', 'PACKAGE', $id, 'UPDATED', $values['name'], [
                    'name' => Row::string($before, 'name'),
                    'priceCents' => Row::int($before, 'priceCents'),
                    'sessionCount' => Row::int($before, 'sessionCount'),
                    'serviceIds' => implode(',', $beforeServices),
                ], $after);
            }
            foreach ($serviceIds as $order => $serviceId) {
                Sql::run($pdo, 'INSERT INTO package_service (packageId, serviceId, sortOrder) VALUES (?, ?, ?)', [$id, $serviceId, $order]);
            }
            Publication::request($pdo);

            return $id;
        });
    }

    public static function setArchived(PDO $pdo, string $id, bool $archived): void
    {
        Transaction::run($pdo, static function (PDO $pdo) use ($id, $archived): void {
            $row = Sql::rows($pdo, 'SELECT name, isArchived FROM package WHERE id = ? FOR UPDATE', [$id])[0] ?? throw new AdminException(AdminException::NOT_FOUND);
            Sql::run($pdo, 'UPDATE package SET isArchived = ? WHERE id = ?', [$archived ? 1 : 0, $id]);
            Audit::write($pdo, 'ADMIN', 'admin', 'PACKAGE', $id, $archived ? 'ARCHIVED' : 'RESTORED', Row::string($row, 'name'), ['isArchived' => Row::bool($row, 'isArchived')], ['isArchived' => $archived]);
            Publication::request($pdo);
        });
    }

    public static function move(PDO $pdo, string $id, string $direction): void
    {
        AdminCatalog::move($pdo, 'package', 'PACKAGE', null, $id, $direction);
    }

    /** Pose ou retire l'affiche ; renvoie l'ancienne. */
    public static function setImage(PDO $pdo, string $id, ?string $url): ?string
    {
        return Transaction::run($pdo, static function (PDO $pdo) use ($id, $url): ?string {
            $row = Sql::rows($pdo, 'SELECT name, imageUrl FROM package WHERE id = ? FOR UPDATE', [$id])[0] ?? throw new AdminException(AdminException::NOT_FOUND);
            $previous = Row::nullableString($row, 'imageUrl');
            Sql::run($pdo, 'UPDATE package SET imageUrl = ? WHERE id = ?', [$url, $id]);
            Audit::write($pdo, 'ADMIN', 'admin', 'PACKAGE', $id, $url === null ? 'FILE_REMOVED' : 'FILE_ASSIGNED', Row::string($row, 'name'), ['imageUrl' => $previous], ['imageUrl' => $url]);
            Publication::request($pdo);

            return $previous;
        });
    }
}
