<?php

declare(strict_types=1);

/*
 * Remplit une base de développement ou de recette avec le catalogue de
 * `seeds/catalog.sql`. Refuse de toucher une base de production : il efface le
 * catalogue avant de l'écrire, ce qui écraserait les prix et les textes
 * qu'Arzu a modifiés.
 */

use Arbeaute\Database\Database;
use Arbeaute\Database\DatabaseConfig;
use Arbeaute\Database\Migrator;
use Arbeaute\Env;
use Dotenv\Dotenv;

require dirname(__DIR__) . '/vendor/autoload.php';

if (PHP_SAPI !== 'cli') {
    exit(1);
}

Dotenv::createImmutable($argv[1] ?? dirname(__DIR__))->safeLoad();
if ((Env::get('APP_ENV') ?? 'production') === 'production') {
    fwrite(STDERR, "Refusé : APP_ENV vaut production.\n");
    exit(1);
}

$pdo = Database::connect(DatabaseConfig::fromEnvironment());
foreach (Migrator::statements((string) file_get_contents(dirname(__DIR__) . '/seeds/catalog.sql')) as $statement) {
    $pdo->exec($statement);
}
echo "Catalogue de développement chargé.\n";
