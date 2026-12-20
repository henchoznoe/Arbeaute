<?php

declare(strict_types=1);

namespace Arbeaute\Import;

use Arbeaute\Media\MediaException;
use Arbeaute\Media\MediaStore;
use PDO;
use RuntimeException;

/**
 * Lit la base PostgreSQL de la version Vercel (Neon) et prépare l'import :
 * `data.json` (les lignes, converties pour MariaDB), `report.json` (comptes et
 * sommes de contrôle) et `media/uploads` (les fichiers de Vercel Blob,
 * préparés comme un envoi depuis l'administration).
 *
 * La lecture se fait dans une seule transaction en lecture seule et en
 * REPEATABLE READ : un instantané cohérent, et aucune écriture possible sur
 * la production. Noms de tables et de colonnes sont identiques des deux côtés
 * (`0001_initial.sql` les reprend de `schema.prisma`).
 */
final class NeonExport
{
    /** Ordre d'insertion : chaque table après celles qu'elle référence. */
    public const array TABLES = [
        'service_category', 'service', 'package', 'package_service',
        'weekly_availability', 'availability_exception', 'booking_settings', 'agenda_settings',
        'customer', 'customer_package', 'customer_package_service', 'appointment', 'package_session',
        'appointment_request', 'appointment_activity', 'audit_event', 'email_delivery',
    ];
    /** `rate_limit_bucket` est passager ; `_prisma_migrations` n'a pas d'équivalent. */
    private const string BLOB_HOST = '.public.blob.vercel-storage.com';

    /** @var array<string, string> adresse Blob → adresse `/media/uploads/…` */
    private array $media = [];

    /** @var list<string> fichiers introuvables, retirés (répétition seulement) */
    private array $missing = [];

    /**
     * @param bool $dropMissingMedia répétition sur une base de développement,
     *   dont les photos de démonstration n'existent pas dans Blob ; jamais pour
     *   la vraie bascule.
     */
    public function __construct(private readonly PDO $source, private readonly string $output, private readonly bool $dropMissingMedia = false)
    {
    }

    /** Connexion à partir de `postgres://utilisateur:motdepasse@hôte:port/base?sslmode=require`. */
    public static function connect(string $url): PDO
    {
        $parts = parse_url($url);
        if (!is_array($parts) || !in_array($parts['scheme'] ?? '', ['postgres', 'postgresql'], true) || !isset($parts['host'], $parts['path'])) {
            throw new RuntimeException('NEON_DATABASE_URL illisible : postgres://utilisateur:motdepasse@hôte/base attendu.');
        }
        parse_str($parts['query'] ?? '', $query);
        $dsn = sprintf('pgsql:host=%s;port=%d;dbname=%s;sslmode=%s', $parts['host'], $parts['port'] ?? 5432, ltrim($parts['path'], '/'), is_string($query['sslmode'] ?? null) ? $query['sslmode'] : 'require');

        return new PDO($dsn, rawurldecode($parts['user'] ?? ''), rawurldecode($parts['pass'] ?? ''), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }

    /**
     * @param callable(string): string $download adresse → chemin d'un fichier temporaire
     * @return array<string, mixed> le rapport
     */
    public function run(callable $download): array
    {
        if (!is_dir($this->output) && !mkdir($this->output, 0700, true) && !is_dir($this->output)) {
            throw new RuntimeException("Dossier de sortie impossible à créer : {$this->output}");
        }
        $this->source->exec("SET TIME ZONE 'UTC'");
        $this->source->exec('BEGIN ISOLATION LEVEL REPEATABLE READ READ ONLY');
        try {
            $types = $this->columnTypes();
            $tables = [];
            foreach (self::TABLES as $table) {
                $columns = array_keys($types[$table] ?? throw new RuntimeException("Table absente de la source : {$table}"));
                $statement = $this->source->query('SELECT ' . implode(', ', array_map(static fn (string $column): string => '"' . $column . '"', $columns)) . " FROM \"{$table}\" ORDER BY 1");
                if ($statement === false) {
                    throw new RuntimeException("Lecture impossible : {$table}");
                }
                $rows = [];
                /** @var list<array<string, mixed>> $fetched */
                $fetched = $statement->fetchAll(PDO::FETCH_ASSOC);
                foreach ($fetched as $row) {
                    $converted = [];
                    foreach ($columns as $column) {
                        $converted[] = self::convert($row[$column] ?? null, $types[$table][$column]);
                    }
                    $rows[] = $converted;
                }
                $tables[$table] = ['columns' => $columns, 'rows' => $rows];
            }
        } finally {
            $this->source->exec('ROLLBACK');
        }

        $tables = $this->importMedia($tables, $download);
        $report = ImportChecks::compute($tables);
        self::write("{$this->output}/data.json", ['tables' => $tables]);
        $summary = $report + ['media' => count($this->media), 'missingMedia' => $this->missing];
        self::write("{$this->output}/report.json", $summary);

        return $summary;
    }

    /** @return array<string, array<string, string>> table → colonne → type PostgreSQL */
    private function columnTypes(): array
    {
        $statement = $this->source->query("SELECT table_name, column_name, data_type FROM information_schema.columns WHERE table_schema = 'public' ORDER BY table_name, ordinal_position");
        $types = [];
        foreach ($statement === false ? [] : $statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (is_array($row) && is_string($row['table_name'] ?? null) && is_string($row['column_name'] ?? null) && is_string($row['data_type'] ?? null)) {
                $types[$row['table_name']][$row['column_name']] = $row['data_type'];
            }
        }

        return $types;
    }

    /** Valeur PostgreSQL → valeur MariaDB. */
    public static function convert(mixed $value, string $type): float|int|string|null
    {
        if ($value === null) {
            return null;
        }
        return match (true) {
            $type === 'boolean' => ($value === true || $value === 't' || $value === 'true' || $value === 1) ? 1 : 0,
            str_starts_with($type, 'timestamp') => self::instant(is_scalar($value) ? (string) $value : ''),
            // `visibleDays Int[]` : « {1,2,3} » devient « [1,2,3] ».
            $type === 'ARRAY' => json_encode(array_map('intval', array_filter(explode(',', trim(is_scalar($value) ? (string) $value : '', '{}')), static fn (string $item): bool => $item !== '')), JSON_THROW_ON_ERROR),
            is_int($value), is_float($value) => $value,
            is_scalar($value) => (string) $value,
            default => throw new RuntimeException("Valeur inattendue de type {$type}."),
        };
    }

    /** « 2026-08-10 06:00:00.123+00 » → « 2026-08-10 06:00:00.123 » (UTC, millisecondes). */
    private static function instant(string $value): string
    {
        $instant = new \DateTimeImmutable($value);

        return $instant->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.v');
    }

    /**
     * Télécharge chaque fichier Blob nommé par une prestation ou un forfait,
     * le prépare dans `media/uploads`, et remplace l'adresse dans les lignes.
     * Un fichier introuvable arrête l'export : une photo perdue au passage se
     * verrait sur le site après la suppression de Vercel Blob.
     *
     * @param array<string, array{columns: list<string>, rows: list<list<bool|float|int|string|null>>}> $tables
     * @param callable(string): string $download
     * @return array<string, array{columns: list<string>, rows: list<list<bool|float|int|string|null>>}>
     */
    private function importMedia(array $tables, callable $download): array
    {
        $store = new MediaStore($this->output . '/media/uploads');
        foreach ([['service', 'imageUrl', 'services', false], ['service', 'consentFormUrl', 'consent', true], ['package', 'imageUrl', 'packages', false]] as [$table, $column, $folder, $pdf]) {
            $index = array_search($column, $tables[$table]['columns'], true);
            $slugIndex = array_search('slug', $tables[$table]['columns'], true);
            if ($index === false || $slugIndex === false) {
                continue;
            }
            foreach ($tables[$table]['rows'] as $position => $row) {
                $url = $row[$index];
                if (!is_string($url) || $url === '') {
                    continue;
                }
                if (in_array($url, $this->missing, true)) {
                    $tables[$table]['rows'][$position][$index] = null;
                    continue;
                }
                if (!isset($this->media[$url])) {
                    $host = parse_url($url, PHP_URL_HOST);
                    if (parse_url($url, PHP_URL_SCHEME) !== 'https' || !is_string($host) || !str_ends_with($host, self::BLOB_HOST)) {
                        throw new RuntimeException("Adresse de fichier inattendue dans {$table}.{$column} : {$url}");
                    }
                    try {
                        $path = $download($url);
                    } catch (RuntimeException $exception) {
                        if (!$this->dropMissingMedia) {
                            throw $exception;
                        }
                        $this->missing[] = $url;
                        $tables[$table]['rows'][$position][$index] = null;
                        continue;
                    }
                    try {
                        $name = (string) $row[$slugIndex];
                        $this->media[$url] = $pdf ? $store->storePdf($path, (int) filesize($path), $folder, $name) : $store->storeImage($path, (int) filesize($path), $folder, $name);
                    } catch (MediaException $exception) {
                        throw new RuntimeException("Fichier refusé ({$exception->reason}) : {$url}", 0, $exception);
                    } finally {
                        @unlink($path);
                    }
                }
                $tables[$table]['rows'][$position][$index] = $this->media[$url];
            }
        }

        /** @var array<string, array{columns: list<string>, rows: list<list<bool|float|int|string|null>>}> $tables */
        return $tables;
    }

    /** @param array<string, mixed> $data */
    private static function write(string $file, array $data): void
    {
        file_put_contents($file, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
        chmod($file, 0600);
    }
}
