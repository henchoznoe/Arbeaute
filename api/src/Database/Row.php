<?php

declare(strict_types=1);

namespace Arbeaute\Database;

use UnexpectedValueException;

/**
 * Lecture typée d'une ligne PDO. Sans préparation émulée, MariaDB renvoie des
 * entiers pour INT et TINYINT, et des chaînes pour le reste ; une colonne d'un
 * autre type signale une erreur de requête, pas une donnée à convertir.
 */
final class Row
{
    /** @param array<string, mixed> $row */
    public static function string(array $row, string $column): string
    {
        $value = $row[$column] ?? null;

        return is_string($value) ? $value : throw new UnexpectedValueException("Colonne {$column} : chaîne attendue.");
    }

    /** @param array<string, mixed> $row */
    public static function nullableString(array $row, string $column): ?string
    {
        $value = $row[$column] ?? null;

        return $value === null || is_string($value) ? $value : throw new UnexpectedValueException("Colonne {$column} : chaîne ou NULL attendu.");
    }

    /** @param array<string, mixed> $row */
    public static function int(array $row, string $column): int
    {
        $value = $row[$column] ?? null;

        return is_int($value) ? $value : throw new UnexpectedValueException("Colonne {$column} : entier attendu.");
    }

    /** @param array<string, mixed> $row */
    public static function bool(array $row, string $column): bool
    {
        return self::int($row, $column) === 1;
    }
}
