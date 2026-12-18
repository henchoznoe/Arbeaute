<?php

declare(strict_types=1);

namespace Arbeaute\Database;

use PDOException;
use Throwable;

/** Lit le code métier levé par un trigger (`SIGNAL SQLSTATE '45000'`). */
final class DatabaseSignal
{
    public static function code(Throwable $exception): ?string
    {
        if (!$exception instanceof PDOException || $exception->getCode() !== '45000') {
            return null;
        }

        return preg_match('/\b([a-z]+(?:_[a-z]+)+)\s*$/', $exception->getMessage(), $match) === 1 ? $match[1] : null;
    }

    public static function is(Throwable $exception, string ...$codes): bool
    {
        return in_array(self::code($exception), $codes, true);
    }
}
