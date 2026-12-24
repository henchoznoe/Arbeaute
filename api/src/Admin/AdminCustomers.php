<?php

declare(strict_types=1);

namespace Arbeaute\Admin;

use Arbeaute\Audit\Audit;
use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Database\Transaction;
use Arbeaute\Reservation\Customers;
use Arbeaute\Reservation\Identity;
use Arbeaute\Reservation\LocalTime;
use Arbeaute\Support\French;
use DateTimeImmutable;
use InvalidArgumentException;
use PDO;

/**
 * Port de `customer-search.ts` et `customer-profile.ts` : retrouver une
 * personne, lire sa fiche, la corriger.
 */
final class AdminCustomers
{
    private const int PAGE_SIZE = 20;
    private const int MAX_PAGE = 500;
    private const array STATUSES = ['CONFIRMED', 'CANCELLED', 'COMPLETED', 'NO_SHOW'];

    /**
     * Les personnes, dernières vues d'abord : une recherche vide montre donc
     * qui est passé récemment. Nom, adresse, ou numéro tel qu'il se lit.
     *
     * @return array{customers: list<array<string, mixed>>, page: int, totalPages: int, totalCount: int}
     */
    public static function searchCustomers(PDO $pdo, string $query, int $requestedPage): array
    {
        ['sql' => $where, 'parameters' => $parameters] = self::searchCondition($query);
        $total = Sql::int($pdo, "SELECT COUNT(*) FROM customer c WHERE {$where}", $parameters);
        [$page, $totalPages] = self::paging($total, $requestedPage);
        $rows = Sql::rows(
            $pdo,
            "SELECT c.id, c.firstName, c.lastName, c.email, c.phone, c.lastSeenAt,
                    (SELECT COUNT(DISTINCT COALESCE(a.visitId, a.id)) FROM appointment a WHERE a.customerId = c.id) AS appointmentCount
               FROM customer c WHERE {$where}
              ORDER BY c.lastSeenAt DESC, c.id
              LIMIT " . self::PAGE_SIZE . ' OFFSET ' . (($page - 1) * self::PAGE_SIZE),
            $parameters,
        );

        return [
            'customers' => array_map(static fn (array $row): array => [
                'id' => Row::string($row, 'id'),
                'firstName' => Row::nullableString($row, 'firstName'),
                'lastName' => Row::string($row, 'lastName'),
                'email' => Row::string($row, 'email'),
                'phone' => Row::string($row, 'phone'),
                'lastSeenAt' => self::iso($row, 'lastSeenAt'),
                '_count' => ['appointments' => Row::int($row, 'appointmentCount')],
            ], $rows),
            'page' => $page,
            'totalPages' => $totalPages,
            'totalCount' => $total,
        ];
    }

    /**
     * La fiche : coordonnées, dix prochains et trente derniers rendez-vous,
     * comptes par état et soin habituel. `null` pour une personne anonymisée.
     *
     * @return array<string, mixed>|null
     */
    public static function profile(PDO $pdo, string $customerId, DateTimeImmutable $now): ?array
    {
        $customer = Sql::rows($pdo, 'SELECT id, firstName, lastName, email, phone, firstSeenAt, lastSeenAt, internalNote, preferences, allergies, remindersEnabled FROM customer WHERE id = ? AND anonymizedAt IS NULL', [$customerId])[0] ?? null;
        if ($customer === null) {
            return null;
        }
        $nowDb = LocalTime::toDatabase($now);
        $select = 'SELECT a.id, a.startsAt, a.endsAt, a.serviceNameSnapshot, a.servicePriceCents, a.hasRealdeals, a.status, a.source, a.customerEmail,
                          c.name AS categoryName, cp.packageNameSnapshot, cp.packagePriceCents, cp.installmentCount, cp.revenueAppointmentId
                     FROM appointment a
                     JOIN service s ON s.id = a.serviceId
                     LEFT JOIN service_category c ON c.id = s.categoryId
                     LEFT JOIN package_session ps ON ps.appointmentId = a.id
                     LEFT JOIN customer_package cp ON cp.id = ps.customerPackageId
                    WHERE a.customerId = ?';
        $upcoming = Sql::rows($pdo, "{$select} AND a.status = 'CONFIRMED' AND a.startsAt >= ? ORDER BY a.startsAt, a.id LIMIT 30", [$customerId, $nowDb]);
        $history = Sql::rows($pdo, "{$select} AND (a.startsAt < ? OR a.status <> 'CONFIRMED') ORDER BY a.startsAt DESC, a.id DESC LIMIT 30", [$customerId, $nowDb]);
        // Une visite compte une fois, quel que soit son nombre de soins.
        $statusCounts = array_fill_keys(self::STATUSES, 0);
        foreach (Sql::rows($pdo, 'SELECT status, COUNT(DISTINCT COALESCE(visitId, id)) AS total FROM appointment WHERE customerId = ? GROUP BY status', [$customerId]) as $row) {
            $statusCounts[Row::string($row, 'status')] = Row::int($row, 'total');
        }
        // Une visite réalisée n'est plus marquée à la main : un rendez-vous
        // confirmé dont l'heure est passée en est une. `COMPLETED` ne compte
        // plus que ceux marqués par l'ancienne interface.
        $totalVisits = Sql::int($pdo, "SELECT COUNT(DISTINCT COALESCE(visitId, id)) FROM appointment
             WHERE customerId = ? AND (status = 'COMPLETED' OR (status = 'CONFIRMED' AND endsAt < ?))", [$customerId, $nowDb]);

        // Compté sur le couple groupe + prestation : le catalogue propose
        // plusieurs « Visage », les additionner inventerait un soin habituel.
        $serviceCounts = [];
        foreach ($history as $row) {
            $status = Row::string($row, 'status');
            if (in_array($status, ['CONFIRMED', 'COMPLETED'], true) && LocalTime::fromDatabase(Row::string($row, 'endsAt')) <= $now) {
                $label = French::serviceLabel(Row::string($row, 'serviceNameSnapshot'), Row::nullableString($row, 'categoryName'));
                $serviceCounts[$label] = ($serviceCounts[$label] ?? 0) + 1;
            }
        }
        uksort($serviceCounts, static fn (string $a, string $b): int => [$serviceCounts[$b], $a] <=> [$serviceCounts[$a], $b]);

        return [
            'customer' => [
                'id' => Row::string($customer, 'id'),
                'firstName' => Row::nullableString($customer, 'firstName'),
                'lastName' => Row::string($customer, 'lastName'),
                'email' => Row::string($customer, 'email'),
                'phone' => Row::string($customer, 'phone'),
                'firstSeenAt' => self::iso($customer, 'firstSeenAt'),
                'lastSeenAt' => self::iso($customer, 'lastSeenAt'),
                'internalNote' => Row::nullableString($customer, 'internalNote'),
                'preferences' => Row::nullableString($customer, 'preferences'),
                'allergies' => Row::nullableString($customer, 'allergies'),
                'remindersEnabled' => Row::bool($customer, 'remindersEnabled'),
            ],
            'upcoming' => array_map(self::appointment(...), $upcoming),
            'history' => array_map(self::appointment(...), $history),
            'statusCounts' => $statusCounts,
            // En lignes, comme les listes : sert à dire qu'il en reste à montrer.
            'totalAppointments' => Sql::int($pdo, 'SELECT COUNT(*) FROM appointment WHERE customerId = ?', [$customerId]),
            'totalVisits' => $totalVisits,
            'usualServiceLabel' => array_key_first($serviceCounts),
        ];
    }

    /**
     * Corrige la fiche. Une adresse ne désigne qu'une personne ; les
     * rendez-vous à venir suivent les nouvelles coordonnées, les passés
     * gardent celles d'alors. Le trigger `customer_identity_version_trigger`
     * expire les sessions ouvertes si l'adresse ou le téléphone change.
     *
     * @param array{firstName: ?string, lastName: string, email: string, phone: string, internalNote: ?string, preferences: ?string, allergies: ?string} $input
     * @return int Le nombre de rendez-vous à venir réalignés.
     */
    public static function update(PDO $pdo, string $customerId, array $input, DateTimeImmutable $now): int
    {
        return Transaction::run($pdo, static function (PDO $pdo) use ($customerId, $input, $now): int {
            $current = Sql::rows($pdo, 'SELECT firstName, lastName, emailNormalized, phoneNormalized, internalNote, preferences, allergies FROM customer WHERE id = ? AND anonymizedAt IS NULL FOR UPDATE', [$customerId])[0]
                ?? throw new AdminException(AdminException::NOT_FOUND);
            if (Sql::int($pdo, 'SELECT COUNT(*) FROM customer WHERE emailNormalized = ? AND id <> ?', [$input['email'], $customerId]) > 0) {
                throw new AdminException(AdminException::IDENTITY_CONFLICT);
            }
            $searchName = Customers::searchName($input['firstName'], $input['lastName']);
            $identityChanged = Row::string($current, 'emailNormalized') !== $input['email']
                || Row::string($current, 'phoneNormalized') !== $input['phone']
                || Row::nullableString($current, 'firstName') !== $input['firstName']
                || Row::string($current, 'lastName') !== $input['lastName'];
            Sql::run(
                $pdo,
                'UPDATE customer SET firstName = ?, lastName = ?, email = ?, emailNormalized = ?, phone = ?, phoneNormalized = ?, searchName = ?, internalNote = ?, preferences = ?, allergies = ? WHERE id = ?',
                [$input['firstName'], $input['lastName'], $input['email'], $input['email'], $input['phone'], $input['phone'], $searchName, $input['internalNote'], $input['preferences'], $input['allergies'], $customerId],
            );
            // Les e-mails de déplacement et d'annulation lisent la copie portée
            // par le rendez-vous : ne pas la réaligner enverrait les messages à
            // l'ancienne adresse, en silence.
            $updated = Sql::run(
                $pdo,
                "UPDATE appointment SET customerFirstName = ?, customerLastName = ?, customerSearchName = ?, customerEmail = ?, customerPhone = ?
                  WHERE customerId = ? AND status = 'CONFIRMED' AND startsAt >= ?",
                [$input['firstName'], $input['lastName'], $searchName, $input['email'], $input['phone'], $customerId, LocalTime::toDatabase($now)],
            )->rowCount();
            Audit::write($pdo, 'ADMIN', 'admin', 'CUSTOMER', $customerId, 'UPDATED', after: [
                'identityChanged' => $identityChanged,
                'updatedAppointments' => $updated,
                'noteChanged' => Row::nullableString($current, 'internalNote') !== $input['internalNote'],
                'preferencesChanged' => Row::nullableString($current, 'preferences') !== $input['preferences'],
                'allergiesChanged' => Row::nullableString($current, 'allergies') !== $input['allergies'],
            ]);

            return $updated;
        });
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function appointment(array $row): array
    {
        $packageName = Row::nullableString($row, 'packageNameSnapshot');

        return [
            'id' => Row::string($row, 'id'),
            'startsAt' => self::iso($row, 'startsAt'),
            'endsAt' => self::iso($row, 'endsAt'),
            'serviceNameSnapshot' => Row::string($row, 'serviceNameSnapshot'),
            'servicePriceCents' => Row::int($row, 'servicePriceCents'),
            'hasRealdeals' => Row::bool($row, 'hasRealdeals'),
            'status' => Row::string($row, 'status'),
            'source' => Row::string($row, 'source'),
            'customerEmail' => Row::nullableString($row, 'customerEmail'),
            'service' => ['category' => Row::nullableString($row, 'categoryName') === null ? null : ['name' => Row::string($row, 'categoryName')]],
            'packageSession' => $packageName === null ? null : ['customerPackage' => [
                'packageNameSnapshot' => $packageName,
                'packagePriceCents' => Row::int($row, 'packagePriceCents'),
                'installmentCount' => Row::int($row, 'installmentCount'),
                'revenueAppointmentId' => Row::nullableString($row, 'revenueAppointmentId'),
            ]],
        ];
    }

    /** @return array{int, int} La page réellement servie et le nombre de pages. */
    private static function paging(int $total, int $requested): array
    {
        $totalPages = max(1, min(self::MAX_PAGE, (int) ceil($total / self::PAGE_SIZE)));

        return [min(max(1, $requested), $totalPages), $totalPages];
    }

    /**
     * Qui répond à cette recherche, sur l'alias `c` : nom, adresse ou téléphone.
     *
     * @return array{sql: string, parameters: list<string>}
     */
    public static function searchCondition(string $query): array
    {
        $query = trim($query);
        if ($query === '') {
            return ['sql' => 'c.anonymizedAt IS NULL', 'parameters' => []];
        }
        $conditions = ['c.searchName LIKE ?', 'c.emailNormalized LIKE ?'];
        $parameters = ['%' . self::like(Customers::searchName(null, $query)) . '%', '%' . self::like(mb_strtolower($query)) . '%'];
        $digits = ltrim((string) preg_replace('/\D/', '', $query), '0');
        if (strlen($digits) >= 2) {
            $conditions[] = 'c.phoneNormalized LIKE ?';
            $parameters[] = '%' . $digits . '%';
        }

        return ['sql' => 'c.anonymizedAt IS NULL AND (' . implode(' OR ', $conditions) . ')', 'parameters' => $parameters];
    }

    /** Pour `LIKE` : `%` et `_` se cherchent tels quels. */
    public static function like(string $value): string
    {
        return addcslashes($value, '%_\\');
    }

    /** @param array<string, mixed> $row */
    private static function iso(array $row, string $column): string
    {
        return LocalTime::toIso(LocalTime::fromDatabase(Row::string($row, $column)));
    }
}
