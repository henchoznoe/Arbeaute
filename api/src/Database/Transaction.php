<?php

declare(strict_types=1);

namespace Arbeaute\Database;

use PDO;
use PDOException;
use Throwable;

/**
 * Transaction avec reprise sur interblocage, à la place des transactions
 * `Serializable` + reprise sur P2034 de la version Prisma.
 *
 * READ COMMITTED : chaque lecture voit ce qui est validé au moment où elle
 * s'exécute. Combiné au verrou de réservation (BookingLock), le calcul des
 * créneaux se fait toujours sur l'état le plus récent.
 */
final class Transaction
{
    public const int MAX_ATTEMPTS = 3;

    /**
     * @template T
     * @param callable(PDO): T $work
     * @return T
     */
    public static function run(PDO $pdo, callable $work, int $attempts = self::MAX_ATTEMPTS): mixed
    {
        for ($attempt = 1; ; $attempt++) {
            $pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
            $pdo->beginTransaction();
            try {
                $result = $work($pdo);
                $pdo->commit();

                return $result;
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($attempt >= $attempts || !self::isTransient($exception)) {
                    throw $exception;
                }
            }
        }
    }

    /** Interblocage (1213) ou attente de verrou dépassée (1205) : rejouer suffit. */
    private static function isTransient(Throwable $exception): bool
    {
        return $exception instanceof PDOException
            && is_array($exception->errorInfo)
            && in_array($exception->errorInfo[1] ?? null, [1205, 1213], true);
    }
}
