<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Database;

use Arbeaute\Database\Migrator;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MigratorTest extends TestCase
{
    public function testSplitsOnTheActiveDelimiter(): void
    {
        $sql = <<<'SQL'
            -- un commentaire qui finit par un point-virgule ;
            CREATE TABLE t (id INT);
            DELIMITER $$
            CREATE TRIGGER t_bu BEFORE UPDATE ON t FOR EACH ROW
            BEGIN
              SET NEW.id = NEW.id + 1;
            END$$
            DELIMITER ;
            INSERT INTO t VALUES (1);
            SQL;

        self::assertSame([
            'CREATE TABLE t (id INT)',
            "CREATE TRIGGER t_bu BEFORE UPDATE ON t FOR EACH ROW\nBEGIN\n  SET NEW.id = NEW.id + 1;\nEND",
            'INSERT INTO t VALUES (1)',
        ], Migrator::statements($sql));
    }

    public function testRefusesAnUnterminatedStatement(): void
    {
        $this->expectException(RuntimeException::class);
        Migrator::statements('CREATE TABLE t (id INT)');
    }

    public function testTheInitialSchemaSplitsIntoTablesRowsAndTriggers(): void
    {
        $statements = Migrator::statements((string) file_get_contents(dirname(__DIR__, 2) . '/migrations/0001_initial.sql'));
        $count = static fn (string $prefix): int => count(array_filter($statements, static fn (string $s): bool => str_starts_with($s, $prefix)));

        self::assertSame(18, $count('CREATE TABLE'));
        self::assertSame(9, $count('CREATE TRIGGER'));
        self::assertSame(2, $count('INSERT INTO'));
    }
}
