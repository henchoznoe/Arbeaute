<?php

declare(strict_types=1);

/*
 * Applique les migrations en attente. Lancé par remote-release.sh avant la
 * publication, avec le dossier de l'API en ligne (qui contient `.env`) :
 *
 *   php bin/migrate.php /home/<utilisateur>/domains/<domaine>/public_html/api
 */

use Arbeaute\Database\Database;
use Arbeaute\Database\DatabaseConfig;
use Arbeaute\Database\Migrator;
use Dotenv\Dotenv;

require dirname(__DIR__) . '/vendor/autoload.php';

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$envDirectory = $argv[1] ?? dirname(__DIR__);
Dotenv::createImmutable($envDirectory)->safeLoad();

try {
    $migrator = new Migrator(Database::connect(DatabaseConfig::fromEnvironment()), dirname(__DIR__) . '/migrations');
    $applied = $migrator->run();
    echo $applied === [] ? "Base à jour.\n" : 'Migrations appliquées : ' . implode(', ', $applied) . "\n";
} catch (Throwable $exception) {
    fwrite(STDERR, 'Échec de la migration : ' . $exception->getMessage() . "\n");
    exit(1);
}
