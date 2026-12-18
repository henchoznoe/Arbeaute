<?php

declare(strict_types=1);

namespace Arbeaute\Database;

use PDO;
use PDOStatement;
use RuntimeException;

/**
 * Petites lectures typées. Avec ERRMODE_EXCEPTION, PDO lève une exception
 * plutôt que de renvoyer `false` ; ces fonctions le rendent explicite.
 */
final class Sql
{
    /** @param list<scalar|null> $parameters */
    public static function run(PDO $pdo, string $sql, array $parameters = []): PDOStatement
    {
        $statement = $pdo->prepare($sql);
        $statement->execute($parameters);

        return $statement;
    }

    /** @param list<scalar|null> $parameters */
    public static function scalar(PDO $pdo, string $sql, array $parameters = []): mixed
    {
        $value = self::run($pdo, $sql, $parameters)->fetchColumn();
        if ($value === false) {
            throw new RuntimeException('La requête n’a renvoyé aucune ligne.');
        }

        return $value;
    }

    /** @param list<scalar|null> $parameters */
    public static function int(PDO $pdo, string $sql, array $parameters = []): int
    {
        $value = self::scalar($pdo, $sql, $parameters);

        return is_int($value) ? $value : throw new RuntimeException('Entier attendu.');
    }

    /**
     * @param list<scalar|null> $parameters
     * @return list<array<string, mixed>>
     */
    public static function rows(PDO $pdo, string $sql, array $parameters = []): array
    {
        /** @var list<array<string, mixed>> */
        return self::run($pdo, $sql, $parameters)->fetchAll(PDO::FETCH_ASSOC);
    }
}
