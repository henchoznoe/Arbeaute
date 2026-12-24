<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Database;

use Arbeaute\Database\BookingLock;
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

    /**
     * Deux vrais processus, retenus par le verrou jusqu'à ce que tous deux
     * soient prêts : la seconde réservation relit les heures après la première.
     */
    public function testTwoBookingsOfTheSameVisitLeaveExactlyOne(): void
    {
        $this->bookableInstitute();
        $this->service('sourcils', ['categoryId' => 'cat', 'preparationMinutes' => 10]);

        $script = <<<'PHP'
            require 'vendor/autoload.php';
            $pdo = Arbeaute\Database\Database::connect(Arbeaute\Database\DatabaseConfig::fromEnvironment('DB_TEST_'));
            echo "ready\n";
            try {
                (new Arbeaute\Reservation\Appointments($pdo))->book([
                    'visits' => [['startsAt' => new DateTimeImmutable('2026-08-10T06:00:00.000Z'), 'services' => [
                        ['serviceId' => 'svc', 'hasRealdeals' => false],
                        ['serviceId' => 'sourcils', 'hasRealdeals' => false],
                    ]]],
                    'firstName' => null, 'lastName' => 'Dupont', 'email' => $argv[1], 'phone' => '079 123 45 67', 'comment' => null,
                ], new DateTimeImmutable('2026-08-09T00:00:00.000Z'));
                echo 'BOOKED';
            } catch (Arbeaute\Reservation\ReservationException $exception) {
                echo $exception->reason;
            }
            PHP;

        $this->pdo->beginTransaction();
        BookingLock::acquire($this->pdo);
        $processes = [];
        $outputs = [];
        foreach (['une@example.ch', 'autre@example.ch'] as $email) {
            $pipes = [];
            $process = proc_open([PHP_BINARY, '-r', $script, $email], [1 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2));
            self::assertIsResource($process);
            self::assertIsResource($pipes[1] ?? null);
            $processes[] = $process;
            $outputs[] = $pipes[1];
        }
        foreach ($outputs as $output) {
            self::assertSame("ready\n", fgets($output));
        }
        $this->pdo->commit();

        $results = array_map(stream_get_contents(...), $outputs);
        array_map(proc_close(...), $processes);
        sort($results);

        self::assertSame(['BOOKED', 'SLOT_UNAVAILABLE'], $results);
        self::assertSame(2, $this->rowCount('appointment'));
        self::assertSame(1, $this->rowCount('customer'));
    }
}
