<?php

declare(strict_types=1);

namespace Arbeaute\Security;

use Arbeaute\Database\Sql;
use Arbeaute\Reservation\LocalTime;
use Arbeaute\Support\Id;
use Closure;
use DateTimeImmutable;
use PDO;

/**
 * Port de `lib/services/rate-limit.ts` : compteur à fenêtre fixe en base, clé
 * hachée par HMAC pour ne stocker ni adresse IP ni e-mail en clair.
 */
final readonly class RateLimiter
{
    /**
     * Purger les compteurs expirés une fois sur cinquante suffit à borner la
     * table, sans requête de plus sur le chemin de chaque réservation.
     */
    private const float PURGE_PROBABILITY = 0.02;

    /** @var Closure(): float */
    private Closure $random;

    /** @param (Closure(): float)|null $random */
    public function __construct(private PDO $pdo, private string $secret, ?Closure $random = null)
    {
        $this->random = $random ?? static fn (): float => mt_rand() / mt_getrandmax();
    }

    public function check(string $action, string $key, int $limit, int $windowMs, DateTimeImmutable $now): RateLimitResult
    {
        $nowMs = LocalTime::toMilliseconds($now);
        $windowStartMs = intdiv($nowMs, $windowMs) * $windowMs;
        $windowStart = LocalTime::toDatabase(LocalTime::fromMilliseconds($windowStartMs));
        $expiresAt = LocalTime::toDatabase(LocalTime::fromMilliseconds($windowStartMs + $windowMs * 2));
        $keyHash = self::base64Url(hash_hmac('sha256', $key, $this->secret, true));

        Sql::run(
            $this->pdo,
            'INSERT INTO rate_limit_bucket (id, keyHash, action, windowStart, expiresAt) VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE count = count + 1, expiresAt = VALUES(expiresAt)',
            [Id::generate(), $keyHash, $action, $windowStart, $expiresAt],
        );
        $count = Sql::int($this->pdo, 'SELECT count FROM rate_limit_bucket WHERE keyHash = ? AND action = ? AND windowStart = ?', [$keyHash, $action, $windowStart]);

        if (($this->random)() < self::PURGE_PROBABILITY) {
            Sql::run($this->pdo, 'DELETE FROM rate_limit_bucket WHERE expiresAt < ?', [LocalTime::toDatabase($now)]);
        }

        return new RateLimitResult(
            $count <= $limit,
            max(0, $limit - $count),
            max(1, (int) ceil(($windowStartMs + $windowMs - $nowMs) / 1000)),
        );
    }

    private static function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
