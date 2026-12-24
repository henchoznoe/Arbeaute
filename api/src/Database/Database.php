<?php

declare(strict_types=1);

namespace Arbeaute\Database;

use Closure;
use PDO;
use PDOException;
use Pdo\Mysql;

final class Database
{
    /** Hostinger refuse plus de vingt nouvelles connexions par seconde : le temps d'en laisser passer une. */
    private const array RETRY_AFTER_MS = [300, 600, 1_000];

    /**
     * Toute connexion travaille en UTC et en mode strict : les instants sont
     * stockés en UTC, et une valeur tronquée ou invalide doit échouer plutôt
     * que d'être corrigée en silence.
     *
     * @param bool $persistent réutilise la connexion d'une requête précédente ;
     *   PDO annule une transaction restée ouverte avant de la rendre. À
     *   réserver au web : deux appels dans un même script rendraient la même.
     */
    public static function connect(DatabaseConfig $config, bool $persistent = false): PDO
    {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $config->host, $config->port, $config->name);

        return self::retryWhenThrottled(static fn (): PDO => new PDO($dsn, $config->user, $config->password, [
            PDO::ATTR_PERSISTENT => $persistent,
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            Mysql::ATTR_INIT_COMMAND => "SET time_zone = '+00:00', sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'",
        ]), static fn (int $milliseconds) => usleep($milliseconds * 1_000));
    }

    /**
     * Seul le refus dû au débit se retente ; un mauvais mot de passe ou une base
     * arrêtée échouent tout de suite.
     *
     * @param Closure(): PDO $open
     * @param Closure(int): void $wait
     */
    public static function retryWhenThrottled(Closure $open, Closure $wait): PDO
    {
        foreach (self::RETRY_AFTER_MS as $milliseconds) {
            try {
                return $open();
            } catch (PDOException $exception) {
                if (!str_contains($exception->getMessage(), '[2002] Operation not permitted')) {
                    throw $exception;
                }
                $wait($milliseconds);
            }
        }

        return $open();
    }
}
