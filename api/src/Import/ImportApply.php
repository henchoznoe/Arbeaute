<?php

declare(strict_types=1);

namespace Arbeaute\Import;

use Arbeaute\Catalog\Publication;
use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use PDO;
use RuntimeException;

/**
 * Charge dans MariaDB ce que `NeonExport` a préparé, puis vérifie que les
 * comptes et les sommes sont identiques à ceux lus dans Neon. Un écart annule
 * tout : la base reste vide, prête pour un nouvel essai.
 *
 * Deux règles de MariaDB demandent un ordre particulier :
 * - une séance ne se rattache qu'à un forfait actif (trigger) ; les forfaits
 *   annulés depuis sont donc chargés actifs, puis reçoivent leur vrai statut
 *   une fois leurs séances en place ;
 * - les clés étrangères croisées (un forfait nomme son rendez-vous de
 *   recette, qui est chargé après) sont vérifiées en fin de chargement.
 */
final class ImportApply
{
    /** Tables qui ne doivent rien contenir avant un premier import. */
    private const array MUST_BE_EMPTY = ['service', 'customer', 'appointment', 'audit_event'];
    private const int BATCH = 200;

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param array{tables: array<string, array{columns: list<string>, rows: list<list<bool|float|int|string|null>>}>} $data
     * @param array{counts: array<string, int>, checks: array<string, int|string>} $expected
     * @return array{counts: array<string, int>, checks: array<string, int|string>}
     */
    public function run(array $data, array $expected, bool $replace): array
    {
        if ($replace) {
            $this->truncate();
        } else {
            foreach (self::MUST_BE_EMPTY as $table) {
                if (Sql::int($this->pdo, "SELECT COUNT(*) FROM {$table}") > 0) {
                    throw new RuntimeException("La table {$table} n'est pas vide. Relancez avec --replace pour la remplacer (tout son contenu sera effacé).");
                }
            }
        }

        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        $this->pdo->beginTransaction();
        try {
            // Les lignes uniques créées par les migrations sont remplacées par celles de Neon.
            foreach (['booking_settings', 'agenda_settings'] as $singleton) {
                $this->pdo->exec("DELETE FROM {$singleton}");
            }
            $cancelled = [];
            foreach (NeonExport::TABLES as $table) {
                $columns = $data['tables'][$table]['columns'] ?? throw new RuntimeException("Table absente de l'export : {$table}");
                $rows = $data['tables'][$table]['rows'];
                if ($table === 'customer_package') {
                    [$rows, $cancelled] = self::activateCancelled($columns, $rows);
                }
                $this->insert($table, $columns, $rows);
            }
            foreach ($cancelled as $id => $values) {
                Sql::run($this->pdo, "UPDATE customer_package SET status = 'CANCELLED', cancelledAt = ? WHERE id = ?", [$values, $id]);
            }
            $this->assertForeignKeys();
            $actual = ImportChecks::fromDatabase($this->pdo);
            if ($actual != $expected) {
                throw new RuntimeException("Les contrôles ne correspondent pas à l'export :\n" . self::difference($expected, $actual));
            }
            Publication::request($this->pdo);
            $this->pdo->commit();
        } catch (\Throwable $exception) {
            $this->pdo->rollBack();
            throw $exception;
        } finally {
            $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        }

        return $actual;
    }

    /**
     * @param list<string> $columns
     * @param list<list<bool|float|int|string|null>> $rows
     * @return array{0: list<list<bool|float|int|string|null>>, 1: array<string, string|null>}
     */
    private static function activateCancelled(array $columns, array $rows): array
    {
        $status = array_search('status', $columns, true);
        $id = array_search('id', $columns, true);
        $cancelledAt = array_search('cancelledAt', $columns, true);
        $cancelled = [];
        if ($status === false || $id === false || $cancelledAt === false) {
            return [$rows, $cancelled];
        }
        foreach ($rows as $position => $row) {
            if ($row[$status] === 'CANCELLED') {
                $cancelled[(string) $row[$id]] = is_string($row[$cancelledAt]) ? $row[$cancelledAt] : null;
                $rows[$position][$status] = 'ACTIVE';
                $rows[$position][$cancelledAt] = null;
            }
        }

        /** @var list<list<bool|float|int|string|null>> $rows */
        return [$rows, $cancelled];
    }

    /**
     * @param list<string> $columns
     * @param list<list<bool|float|int|string|null>> $rows
     */
    private function insert(string $table, array $columns, array $rows): void
    {
        $quoted = implode(', ', array_map(static fn (string $column): string => "`{$column}`", $columns));
        $placeholders = '(' . implode(', ', array_fill(0, count($columns), '?')) . ')';
        foreach (array_chunk($rows, self::BATCH) as $chunk) {
            Sql::run(
                $this->pdo,
                "INSERT INTO `{$table}` ({$quoted}) VALUES " . implode(', ', array_fill(0, count($chunk), $placeholders)),
                array_merge(...array_map(static fn (array $row): array => array_map(static fn (bool|float|int|string|null $value): float|int|string|null => is_bool($value) ? (int) $value : $value, $row), $chunk)),
            );
        }
    }

    /** Les clés étrangères, désactivées pendant le chargement, sont vérifiées ici. */
    private function assertForeignKeys(): void
    {
        $references = Sql::rows($this->pdo, 'SELECT TABLE_NAME AS child, COLUMN_NAME AS col, REFERENCED_TABLE_NAME AS parent, REFERENCED_COLUMN_NAME AS parentCol
            FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL');
        foreach ($references as $reference) {
            $child = Row::string($reference, 'child');
            $column = Row::string($reference, 'col');
            $parent = Row::string($reference, 'parent');
            $parentColumn = Row::string($reference, 'parentCol');
            $orphans = Sql::int($this->pdo, "SELECT COUNT(*) FROM `{$child}` c WHERE c.`{$column}` IS NOT NULL AND NOT EXISTS (SELECT 1 FROM `{$parent}` p WHERE p.`{$parentColumn}` = c.`{$column}`)");
            if ($orphans > 0) {
                throw new RuntimeException("{$orphans} ligne(s) de {$child}.{$column} ne trouvent pas leur {$parent}.");
            }
        }
    }

    /** Vide les tables importées. `TRUNCATE` passe outre les triggers d'ajout seul du journal. */
    private function truncate(): void
    {
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach (array_reverse(NeonExport::TABLES) as $table) {
                $this->pdo->exec("TRUNCATE TABLE `{$table}`");
            }
            $this->pdo->exec('DELETE FROM rate_limit_bucket');
        } finally {
            $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        }
    }

    /**
     * @param array{counts: array<string, int>, checks: array<string, int|string>} $expected
     * @param array{counts: array<string, int>, checks: array<string, int|string>} $actual
     */
    private static function difference(array $expected, array $actual): string
    {
        $lines = [];
        foreach (['counts', 'checks'] as $group) {
            foreach ($expected[$group] as $key => $value) {
                if (($actual[$group][$key] ?? null) != $value) {
                    $lines[] = sprintf('  %s.%s : attendu %s, trouvé %s', $group, $key, (string) $value, (string) ($actual[$group][$key] ?? '—'));
                }
            }
        }

        return implode("\n", $lines);
    }
}
