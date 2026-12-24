<?php

declare(strict_types=1);

namespace Arbeaute\Security;

use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Database\Transaction;
use Arbeaute\Reservation\LocalTime;
use DateTimeImmutable;
use PDO;

/**
 * Le code à six chiffres qui prouve qu'on lit bien la boîte e-mail. Il sert une
 * fois, un quart d'heure au plus, et cinq essais ratés le détruisent.
 */
final readonly class LoginCodes
{
    public const int VALID_MINUTES = 15;
    private const int MAX_ATTEMPTS = 5;

    public function __construct(private PDO $pdo, private string $secret)
    {
    }

    /** Remplace le code précédent. */
    public function issue(string $customerId, DateTimeImmutable $now): string
    {
        $code = sprintf('%06d', random_int(0, 999_999));
        Sql::run(
            $this->pdo,
            'INSERT INTO login_code (customerId, codeHash, attempts, expiresAt) VALUES (?, ?, 0, ?)
             ON DUPLICATE KEY UPDATE codeHash = VALUES(codeHash), attempts = 0, expiresAt = VALUES(expiresAt)',
            [$customerId, $this->hash($customerId, $code), LocalTime::toDatabase($now->modify('+' . self::VALID_MINUTES . ' minutes'))],
        );

        return $code;
    }

    /** @return 'OK'|'CODE_WRONG'|'CODE_EXPIRED' */
    public function redeem(string $customerId, string $code, DateTimeImmutable $now): string
    {
        return Transaction::run($this->pdo, function (PDO $pdo) use ($customerId, $code, $now): string {
            $row = Sql::rows($pdo, 'SELECT codeHash, attempts, expiresAt FROM login_code WHERE customerId = ? FOR UPDATE', [$customerId])[0] ?? null;
            if ($row === null || Row::int($row, 'attempts') >= self::MAX_ATTEMPTS || LocalTime::fromDatabase(Row::string($row, 'expiresAt')) <= $now) {
                return 'CODE_EXPIRED';
            }
            if (!hash_equals(Row::string($row, 'codeHash'), $this->hash($customerId, $code))) {
                Sql::run($pdo, 'UPDATE login_code SET attempts = attempts + 1 WHERE customerId = ?', [$customerId]);

                return 'CODE_WRONG';
            }
            Sql::run($pdo, 'DELETE FROM login_code WHERE customerId = ?', [$customerId]);

            return 'OK';
        });
    }

    private function hash(string $customerId, string $code): string
    {
        return hash_hmac('sha256', "login-code:{$customerId}:{$code}", $this->secret);
    }
}
