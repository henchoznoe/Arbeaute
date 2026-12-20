<?php

declare(strict_types=1);

/*
 * Phase 7 — lecture de la base Neon de la version Vercel, sur le poste de Noé
 * (jamais sur le serveur, qui n'a pas l'extension PostgreSQL) :
 *
 *   NEON_DATABASE_URL='postgres://…' docker compose run --rm -e NEON_DATABASE_URL api \
 *     php bin/import-export.php storage/import
 *
 * Produit `data.json`, `report.json` et `media/uploads/` dans le dossier donné.
 * `--drop-missing-media` (répétition sur une base de développement seulement)
 * retire les fichiers introuvables au lieu d'arrêter l'export.
 * La base source n'est lue que dans une transaction en lecture seule.
 */

use Arbeaute\Import\NeonExport;

require dirname(__DIR__) . '/vendor/autoload.php';

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$arguments = is_array($_SERVER['argv'] ?? null) ? $_SERVER['argv'] : [];
$output = is_string($arguments[1] ?? null) ? $arguments[1] : '';
$url = getenv('NEON_DATABASE_URL');
if ($output === '' || !is_string($url) || $url === '') {
    fwrite(STDERR, "Usage : NEON_DATABASE_URL=… php bin/import-export.php <dossier>\n");
    exit(2);
}
if (is_dir($output) && (glob("{$output}/*") ?: []) !== []) {
    fwrite(STDERR, "Le dossier {$output} n'est pas vide : choisissez-en un nouveau.\n");
    exit(2);
}

$download = static function (string $url): string {
    $path = tempnam(sys_get_temp_dir(), 'blob');
    $context = stream_context_create(['http' => ['timeout' => 30, 'follow_location' => 0]]);
    $body = $path === false ? false : @file_get_contents($url, false, $context);
    if ($path === false || $body === false || $body === '') {
        throw new RuntimeException("Téléchargement impossible : {$url}");
    }
    file_put_contents($path, $body);

    return $path;
};

try {
    $report = (new NeonExport(NeonExport::connect($url), rtrim($output, '/'), in_array('--drop-missing-media', $arguments, true)))->run($download);
    echo json_encode($report, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), "\n";
    echo "Export prêt dans {$output}.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, 'Échec de l’export : ' . $exception->getMessage() . "\n");
    exit(1);
}
