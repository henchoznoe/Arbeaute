<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Database;

use Arbeaute\Database\Database;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;

/** Le refus de Hostinger au-delà de vingt connexions par seconde. */
final class DatabaseTest extends TestCase
{
    private const string THROTTLED = 'SQLSTATE[HY000] [2002] Operation not permitted';

    /** @var list<int> */
    private array $waits = [];

    public function testWaitsThenConnectsWhenHostingerRefuses(): void
    {
        self::assertInstanceOf(PDO::class, $this->connect(self::THROTTLED, 2));
        self::assertSame([300, 600], $this->waits);
    }

    public function testGivesUpAfterAFewRefusals(): void
    {
        try {
            $this->connect(self::THROTTLED, 99);
            self::fail('Le refus aurait dû remonter.');
        } catch (PDOException $exception) {
            self::assertSame(self::THROTTLED, $exception->getMessage());
        }
        self::assertSame([300, 600, 1_000], $this->waits);
    }

    public function testDoesNotRetryAnotherFailure(): void
    {
        try {
            $this->connect('SQLSTATE[HY000] [1045] Access denied', 1);
            self::fail('L’erreur aurait dû remonter.');
        } catch (PDOException) {
            self::assertSame([], $this->waits);
        }
    }

    private function connect(string $message, int $failures): PDO
    {
        return Database::retryWhenThrottled(static function () use ($message, &$failures): PDO {
            if ($failures-- > 0) {
                throw new PDOException($message);
            }

            return self::createStub(PDO::class);
        }, function (int $milliseconds): void {
            $this->waits[] = $milliseconds;
        });
    }
}
