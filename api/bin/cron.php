<?php

declare(strict_types=1);

/*
 * Tâches planifiées, lancées en ligne de commande par les crons de hPanel
 * (jamais par HTTP) :
 *
 *   php api/bin/cron.php publish     toutes les 5 minutes : lance la mise en
 *                                    ligne si le catalogue a changé
 *   php api/bin/cron.php published   appelé par remote-release.sh après une
 *                                    publication : note l'instant de lecture
 *                                    du catalogue que le site contient
 *
 * Les rappels, le bilan hebdomadaire, la file d'e-mails et la sauvegarde
 * s'ajoutent en phase 6.
 */

use Arbeaute\Catalog\GithubDispatcher;
use Arbeaute\Catalog\Publication;
use Arbeaute\Config;
use Arbeaute\Database\Database;
use Arbeaute\Database\DatabaseConfig;
use Dotenv\Dotenv;

require dirname(__DIR__) . '/vendor/autoload.php';

if (PHP_SAPI !== 'cli') {
    exit(1);
}

Dotenv::createImmutable(dirname(__DIR__))->safeLoad();
$task = $argv[1] ?? '';

try {
    $pdo = Database::connect(DatabaseConfig::fromEnvironment());
    $config = Config::fromEnvironment();
    switch ($task) {
        case 'publish':
            $dispatcher = $config->githubDispatchToken === '' ? null : new GithubDispatcher($config->githubDispatchToken, $config->githubRepository);
            echo Publication::dispatchIfDue($pdo, $dispatcher), "\n";
            break;
        case 'published':
            // Écrit par scripts/package.ts quand le build a lu le catalogue en ligne.
            $file = dirname(__DIR__) . '/catalog-version.txt';
            if (!is_file($file)) {
                echo "Catalogue de l’instantané : rien à noter.\n";
                break;
            }
            Publication::markPublished($pdo, trim((string) file_get_contents($file)));
            echo "Publication notée.\n";
            break;
        default:
            fwrite(STDERR, "Tâche inconnue. Tâches : publish, published.\n");
            exit(2);
    }
} catch (Throwable $exception) {
    fwrite(STDERR, "Échec de {$task} : " . $exception->getMessage() . "\n");
    exit(1);
}
