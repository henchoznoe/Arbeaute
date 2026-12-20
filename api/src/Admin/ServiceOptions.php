<?php

declare(strict_types=1);

namespace Arbeaute\Admin;

use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use PDO;

/**
 * Les soins proposés par le formulaire de rendez-vous, dans l'ordre du
 * catalogue, sous la forme qu'attend `ServicePicker`.
 */
final class ServiceOptions
{
    /** @return list<array{id: string, name: string, durationMinutes: int, priceCents: int, isArchived: bool, category: array{name: string}|null}> */
    public static function bookable(PDO $pdo): array
    {
        return self::query($pdo, 's.isArchived = 0', []);
    }

    /**
     * Pour modifier un rendez-vous : son soin reste proposé même s'il a été
     * retiré du catalogue depuis.
     *
     * @return list<array{id: string, name: string, durationMinutes: int, priceCents: int, isArchived: bool, category: array{name: string}|null}>
     */
    public static function forAppointment(PDO $pdo, string $currentServiceId): array
    {
        return self::query($pdo, '(s.isArchived = 0 OR s.id = ?)', [$currentServiceId]);
    }

    /**
     * Les soins prévus par un forfait vendu, par ordre alphabétique.
     *
     * @return list<array{id: string, name: string, durationMinutes: int, priceCents: int, isArchived: bool, category: array{name: string}|null}>
     */
    public static function forPackage(PDO $pdo, string $customerPackageId): array
    {
        return self::query($pdo, 's.id IN (SELECT serviceId FROM customer_package_service WHERE customerPackageId = ?)', [$customerPackageId], 's.name');
    }

    /**
     * @param list<string> $parameters
     * @return list<array{id: string, name: string, durationMinutes: int, priceCents: int, isArchived: bool, category: array{name: string}|null}>
     */
    private static function query(PDO $pdo, string $where, array $parameters, string $order = 'c.sortOrder IS NULL, c.sortOrder, s.sortOrder, s.name'): array
    {
        return array_map(static fn (array $row): array => [
            'id' => Row::string($row, 'id'),
            'name' => Row::string($row, 'name'),
            'durationMinutes' => Row::int($row, 'durationMinutes'),
            'priceCents' => Row::int($row, 'priceCents'),
            'isArchived' => Row::bool($row, 'isArchived'),
            'category' => Row::nullableString($row, 'categoryName') === null ? null : ['name' => Row::string($row, 'categoryName')],
        ], Sql::rows(
            $pdo,
            "SELECT s.id, s.name, s.durationMinutes, s.priceCents, s.isArchived, c.name AS categoryName
               FROM service s LEFT JOIN service_category c ON c.id = s.categoryId
              WHERE {$where} ORDER BY {$order}",
            $parameters,
        ));
    }
}
