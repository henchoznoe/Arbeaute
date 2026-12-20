<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Database;

use Arbeaute\Database\Database;
use Arbeaute\Database\DatabaseConfig;
use PDO;
use PDOException;
use Arbeaute\Database\Sql;

/**
 * Remplace `prisma/verify-concurrency.ts` : deux connexions réservent la même
 * heure. La seconde doit attendre la première, puis être refusée.
 */
final class ConcurrencyTest extends DatabaseTestCase
{
    private function secondConnection(): PDO
    {
        $pdo = Database::connect(DatabaseConfig::fromEnvironment('DB_TEST_'));
        $pdo->exec('SET SESSION innodb_lock_wait_timeout = 1');

        return $pdo;
    }

    private function insertWith(PDO $pdo, string $id): void
    {
        $pdo->prepare(
            "INSERT INTO appointment (id, serviceId, serviceNameSnapshot, servicePriceCents, serviceDurationMinutes, startsAt, endsAt, occupiedStartsAt, occupiedEndsAt, customerLastName, customerSearchName, source)
             VALUES (?, 'svc', 'Soin', 9000, 60, '2026-08-10 06:00:00', '2026-08-10 07:00:00', '2026-08-10 06:00:00', '2026-08-10 07:00:00', 'Dupont', 'dupont', 'PUBLIC')",
        )->execute([$id]);
    }

    public function testASecondBookingOfTheSameHourWaitsThenFails(): void
    {
        $this->service();
        $other = $this->secondConnection();

        $this->pdo->beginTransaction();
        $this->insertWith($this->pdo, 'first');

        // Tant que la première réservation n'est pas validée, la seconde attend le verrou.
        try {
            $this->insertWith($other, 'second');
            self::fail('La seconde réservation aurait dû attendre le verrou.');
        } catch (PDOException $exception) {
            self::assertStringContainsString('1205', $exception->getMessage());
        }

        $this->pdo->commit();

        // Une fois la première validée, la seconde voit le rendez-vous et est refusée.
        $this->expectSignal('appointment_overlap', fn () => $this->insertWith($other, 'second'));
    }

    public function testARolledBackBookingFreesTheHour(): void
    {
        $this->service();
        $other = $this->secondConnection();

        $this->pdo->beginTransaction();
        $this->insertWith($this->pdo, 'first');
        $this->pdo->rollBack();

        $this->insertWith($other, 'second');
        self::assertSame(1, Sql::int($this->pdo, 'SELECT COUNT(*) FROM appointment'));
    }
}
