<?php

declare(strict_types=1);

/*
 * Phase 7 — chargement dans MariaDB de ce que `import-export.php` a préparé :
 *
 *   php bin/import-apply.php <dossier> [--replace]
 *
 * Sans --replace, la base doit être vide (premier import). Les comptes et les
 * sommes sont comparés à `report.json` ; au moindre écart, rien n'est gardé.
 * Les fichiers de `<dossier>/media/uploads` sont copiés dans le dossier des
 * envois du site, sans écraser l'existant.
 */

use Arbeaute\Config;
use Arbeaute\Database\Database;
use Arbeaute\Database\DatabaseConfig;
use Arbeaute\Import\ImportApply;
use Dotenv\Dotenv;

require dirname(__DIR__) . '/vendor/autoload.php';

if (PHP_SAPI !== 'cli') {
    exit(1);
}
Dotenv::createImmutable(dirname(__DIR__))->safeLoad();
$arguments = is_array($_SERVER['argv'] ?? null) ? $_SERVER['argv'] : [];
$directory = rtrim(is_string($arguments[1] ?? null) ? $arguments[1] : '', '/');
$replace = in_array('--replace', $arguments, true);
if ($directory === '' || !is_file("{$directory}/data.json") || !is_file("{$directory}/report.json")) {
    fwrite(STDERR, "Usage : php bin/import-apply.php <dossier contenant data.json et report.json> [--replace]\n");
    exit(2);
}

try {
    $data = json_decode((string) file_get_contents("{$directory}/data.json"), true, 512, JSON_THROW_ON_ERROR);
    $report = json_decode((string) file_get_contents("{$directory}/report.json"), true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($data) || !is_array($data['tables'] ?? null) || !is_array($report) || !is_array($report['counts'] ?? null) || !is_array($report['checks'] ?? null)) {
        throw new RuntimeException('Fichiers d’import illisibles.');
    }
    /** @var array{tables: array<string, array{columns: list<string>, rows: list<list<bool|float|int|string|null>>}>} $data */
    /** @var array{counts: array<string, int>, checks: array<string, int|string>} $expected */
    $expected = ['counts' => $report['counts'], 'checks' => $report['checks']];
    $actual = (new ImportApply(Database::connect(DatabaseConfig::fromEnvironment())))->run($data, $expected, $replace);

    $source = "{$directory}/media/uploads";
    $target = Config::fromEnvironment()->mediaDirectory();
    $copied = 0;
    if (is_dir($source)) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (!$file instanceof SplFileInfo || !$file->isFile()) {
                continue;
            }
            $destination = $target . substr($file->getPathname(), strlen($source));
            if (!is_dir(dirname($destination))) {
                mkdir(dirname($destination), 0755, true);
            }
            if (!is_file($destination) && copy($file->getPathname(), $destination)) {
                chmod($destination, 0644);
                $copied++;
            }
        }
    }
    echo 'Import réussi : ', json_encode($actual['counts'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), "\n";
    echo "Contrôles identiques à l'export. {$copied} fichier(s) copiés dans {$target}. Mise en ligne du catalogue demandée.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, 'Échec de l’import, rien n’a été gardé : ' . $exception->getMessage() . "\n");
    exit(1);
}
