<?php

declare(strict_types=1);

namespace Arbeaute\Database;

use PDO;
use Pdo\Mysql;

final class Database
{
    /**
     * Toute connexion travaille en UTC et en mode strict : les instants sont
     * stockés en UTC, et une valeur tronquée ou invalide doit échouer plutôt
     * que d'être corrigée en silence.
     */
    public static function connect(DatabaseConfig $config): PDO
    {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $config->host, $config->port, $config->name);

        return new PDO($dsn, $config->user, $config->password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            Mysql::ATTR_INIT_COMMAND => "SET time_zone = '+00:00', sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'",
        ]);
    }
}
