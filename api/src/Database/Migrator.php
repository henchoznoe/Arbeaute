<?php

declare(strict_types=1);

namespace Arbeaute\Database;

use PDO;
use RuntimeException;

/**
 * Applique, dans l'ordre, les fichiers `migrations/NNNN_nom.sql` pas encore
 * passés. Chaque fichier est immuable une fois appliqué : son empreinte est
 * gardée et une modification ultérieure arrête le déploiement plutôt que de
 * laisser deux bases diverger sans le savoir.
 *
 * MariaDB valide implicitement chaque ordre DDL : un fichier interrompu reste
 * appliqué en partie. D'où la règle des migrations courtes, et des
 * suppressions en deux releases.
 */
final readonly class Migrator
{
    private const string LOCK = 'arbeaute_migrations';

    public function __construct(private PDO $pdo, private string $directory)
    {
    }

    /** @return list<string> les versions appliquées par cet appel */
    public function run(): array
    {
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations (
                version VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
                checksum CHAR(64) CHARACTER SET ascii NOT NULL,
                appliedAt DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3)
            ) ENGINE=InnoDB',
        );

        // Deux déploiements simultanés ne doivent jamais appliquer le même fichier.
        if (Sql::int($this->pdo, 'SELECT GET_LOCK(?, 60)', [self::LOCK]) !== 1) {
            throw new RuntimeException('Une autre migration est en cours.');
        }

        try {
            return $this->applyPending();
        } finally {
            Sql::run($this->pdo, 'SELECT RELEASE_LOCK(?)', [self::LOCK]);
        }
    }

    /** @return list<string> */
    private function applyPending(): array
    {
        $applied = [];
        foreach (Sql::rows($this->pdo, 'SELECT version, checksum FROM schema_migrations') as $row) {
            $applied[Row::string($row, 'version')] = Row::string($row, 'checksum');
        }
        $done = [];

        foreach ($this->files() as $version => $path) {
            $sql = (string) file_get_contents($path);
            $checksum = hash('sha256', $sql);

            if (isset($applied[$version])) {
                if (!hash_equals($applied[$version], $checksum)) {
                    throw new RuntimeException("La migration {$version} a été modifiée après avoir été appliquée.");
                }
                continue;
            }

            foreach (self::statements($sql) as $statement) {
                $this->pdo->exec($statement);
            }
            Sql::run($this->pdo, 'INSERT INTO schema_migrations (version, checksum) VALUES (?, ?)', [$version, $checksum]);
            $done[] = $version;
        }

        return $done;
    }

    /** @return array<string, string> version => chemin, dans l'ordre */
    private function files(): array
    {
        $files = [];
        foreach (glob($this->directory . '/*.sql') ?: [] as $path) {
            $version = basename($path, '.sql');
            if (preg_match('/^\d{4}_[a-z0-9_]+$/', $version) !== 1) {
                throw new RuntimeException("Nom de migration invalide : {$version}");
            }
            $files[$version] = $path;
        }
        ksort($files, SORT_STRING);

        return $files;
    }

    /**
     * Découpe un fichier en ordres, en suivant la directive `DELIMITER` du
     * client `mariadb` : les corps de triggers contiennent des `;`.
     * Les lignes de commentaire ne terminent jamais un ordre.
     *
     * @return list<string>
     */
    public static function statements(string $sql): array
    {
        $delimiter = ';';
        $buffer = '';
        $statements = [];

        foreach (preg_split('/\R/', $sql) ?: [] as $line) {
            if (preg_match('/^\s*DELIMITER\s+(\S+)\s*$/i', $line, $match) === 1) {
                $delimiter = $match[1];
                continue;
            }
            $trimmed = rtrim($line);
            if (str_starts_with(ltrim($line), '--')) {
                continue;
            }
            $buffer .= $line . "\n";
            if (str_ends_with($trimmed, $delimiter)) {
                $statement = trim(substr(rtrim($buffer), 0, -strlen($delimiter)));
                if ($statement !== '') {
                    $statements[] = $statement;
                }
                $buffer = '';
            }
        }

        if (trim($buffer) !== '') {
            throw new RuntimeException('Ordre SQL non terminé en fin de fichier.');
        }

        return $statements;
    }
}
