<?php

declare(strict_types=1);

namespace Arbeaute\Import;

use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use PDO;

/**
 * Les contrôles de l'import : mêmes chiffres calculés sur ce qui a été lu dans
 * Neon et sur ce qui est arrivé dans MariaDB. Comptes de lignes par table, et
 * sommes qui toucheraient Arzu si une ligne se perdait (montants, crédits de
 * forfaits, rendez-vous à venir).
 */
final class ImportChecks
{
    /**
     * @param array<string, array{columns: list<string>, rows: list<list<bool|float|int|string|null>>}> $tables
     * @return array{counts: array<string, int>, checks: array<string, int|string>}
     */
    public static function compute(array $tables): array
    {
        $counts = [];
        foreach ($tables as $name => $table) {
            $counts[$name] = count($table['rows']);
        }
        $column = static function (string $table, string $name) use ($tables): array {
            $index = array_search($name, $tables[$table]['columns'] ?? [], true);

            return $index === false ? [] : array_map(static fn (array $row): bool|float|int|string|null => $row[$index], $tables[$table]['rows']);
        };
        $statuses = $column('appointment', 'status');
        $starts = array_filter($column('appointment', 'startsAt'), 'is_string');
        $checks = [
            'appointmentPriceCents' => array_sum(array_map('intval', $column('appointment', 'servicePriceCents'))),
            'packagePriceCents' => array_sum(array_map('intval', $column('customer_package', 'packagePriceCents'))),
            'servicePriceCents' => array_sum(array_map('intval', $column('service', 'priceCents'))),
            'firstAppointment' => $starts === [] ? '' : min($starts),
            'lastAppointment' => $starts === [] ? '' : max($starts),
        ];
        foreach (['CONFIRMED', 'CANCELLED', 'COMPLETED', 'NO_SHOW'] as $status) {
            $checks["appointments{$status}"] = count(array_filter($statuses, static fn (mixed $value): bool => $value === $status));
        }
        foreach (['COUNTED', 'DECISION_REQUIRED', 'RETURNED'] as $state) {
            $checks["sessions{$state}"] = count(array_filter($column('package_session', 'creditState'), static fn (mixed $value): bool => $value === $state));
        }
        $checks['packagesCANCELLED'] = count(array_filter($column('customer_package', 'status'), static fn (mixed $value): bool => $value === 'CANCELLED'));
        ksort($checks);

        return ['counts' => $counts, 'checks' => $checks];
    }

    /** @return array{counts: array<string, int>, checks: array<string, int|string>} */
    public static function fromDatabase(PDO $pdo): array
    {
        $counts = [];
        foreach (NeonExport::TABLES as $table) {
            $counts[$table] = Sql::int($pdo, "SELECT COUNT(*) FROM {$table}");
        }
        $row = Sql::rows($pdo, "SELECT
            (SELECT COALESCE(SUM(servicePriceCents), 0) FROM appointment) AS appointmentPriceCents,
            (SELECT COALESCE(SUM(packagePriceCents), 0) FROM customer_package) AS packagePriceCents,
            (SELECT COALESCE(SUM(priceCents), 0) FROM service) AS servicePriceCents,
            (SELECT COALESCE(DATE_FORMAT(MIN(startsAt), '%Y-%m-%d %H:%i:%s.%f'), '') FROM appointment) AS firstAppointment,
            (SELECT COALESCE(DATE_FORMAT(MAX(startsAt), '%Y-%m-%d %H:%i:%s.%f'), '') FROM appointment) AS lastAppointment,
            (SELECT COUNT(*) FROM customer_package WHERE status = 'CANCELLED') AS packagesCANCELLED")[0] ?? [];
        $checks = [
            // SUM renvoie un DECIMAL, lu comme une chaîne.
            'appointmentPriceCents' => self::number($row['appointmentPriceCents'] ?? 0),
            'packagePriceCents' => self::number($row['packagePriceCents'] ?? 0),
            'servicePriceCents' => self::number($row['servicePriceCents'] ?? 0),
            // %f donne des microsecondes : on revient aux millisecondes de l'export.
            'firstAppointment' => substr(Row::string($row, 'firstAppointment'), 0, 23),
            'lastAppointment' => substr(Row::string($row, 'lastAppointment'), 0, 23),
            'packagesCANCELLED' => Row::int($row, 'packagesCANCELLED'),
        ];
        foreach (['CONFIRMED', 'CANCELLED', 'COMPLETED', 'NO_SHOW'] as $status) {
            $checks["appointments{$status}"] = Sql::int($pdo, 'SELECT COUNT(*) FROM appointment WHERE status = ?', [$status]);
        }
        foreach (['COUNTED', 'DECISION_REQUIRED', 'RETURNED'] as $state) {
            $checks["sessions{$state}"] = Sql::int($pdo, 'SELECT COUNT(*) FROM package_session WHERE creditState = ?', [$state]);
        }
        ksort($checks);

        return ['counts' => $counts, 'checks' => $checks];
    }

    private static function number(mixed $value): int
    {
        return is_int($value) ? $value : (is_numeric($value) ? (int) $value : 0);
    }
}
