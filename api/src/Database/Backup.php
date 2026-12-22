<?php

declare(strict_types=1);

namespace Arbeaute\Database;

use DateTimeImmutable;
use PDO;
use RuntimeException;

/**
 * La sauvegarde de la nuit : toute la base en SQL compressé, dans un dossier
 * privé hors de `public_html`, gardée quatorze jours. Les sauvegardes de
 * Hostinger restent un second filet.
 *
 * Écrite en PHP et non par `mysqldump` : l'hébergement interdit à PHP de
 * lancer un autre programme (`proc_open` désactivé).
 */
final readonly class Backup
{
    public const int KEEP_DAYS = 14;

    public function __construct(private PDO $pdo, private string $directory)
    {
    }

    /** @return string le fichier écrit */
    public function run(DateTimeImmutable $now): string
    {
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            throw new RuntimeException("Dossier de sauvegarde impossible à créer : {$this->directory}");
        }
        $target = sprintf('%s/arbeaute-%s.sql.gz', $this->directory, $now->format('Y-m-d-His'));
        $partial = $target . '.partial';
        // Créé vide en 600 d'abord : les données ne sont jamais lisibles par d'autres.
        if (!touch($partial) || !chmod($partial, 0600) || ($gzip = gzopen($partial, 'wb6')) === false) {
            throw new RuntimeException("Écriture impossible : {$partial}");
        }
        try {
            $this->dump(static function (string $sql) use ($gzip): void {
                if (gzwrite($gzip, $sql . "\n") !== strlen($sql) + 1) {
                    throw new RuntimeException('Écriture de la sauvegarde interrompue (disque plein ?).');
                }
            });
            if (!gzclose($gzip) || !rename($partial, $target)) {
                throw new RuntimeException("Sauvegarde impossible à terminer : {$target}");
            }
        } finally {
            if (is_file($partial)) {
                @unlink($partial);
            }
        }
        $this->prune($now);

        return $target;
    }

    /** @param callable(string): void $write */
    private function dump(callable $write): void
    {
        $write("SET NAMES utf8mb4;\nSET time_zone = '+00:00';\nSET FOREIGN_KEY_CHECKS = 0;");
        // Un instantané cohérent, sans bloquer les réservations.
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $this->pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');
        try {
            foreach (Sql::rows($this->pdo, "SELECT TABLE_NAME AS name FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME") as $table) {
                $name = Row::string($table, 'name');
                $write("DROP TABLE IF EXISTS `{$name}`;\n" . Row::string(Sql::rows($this->pdo, "SHOW CREATE TABLE `{$name}`")[0] ?? [], 'Create Table') . ';');
                $rows = Sql::run($this->pdo, "SELECT * FROM `{$name}`");
                while (is_array($row = $rows->fetch(PDO::FETCH_ASSOC))) {
                    $values = array_map(fn (mixed $value): string => match (true) {
                        $value === null => 'NULL',
                        is_int($value) => (string) $value,
                        is_scalar($value) => $this->pdo->quote((string) $value),
                        default => throw new RuntimeException("Valeur inattendue dans {$name}."),
                    }, $row);
                    $write("INSERT INTO `{$name}` (`" . implode('`, `', array_keys($row)) . '`) VALUES (' . implode(', ', $values) . ');');
                }
            }
            // Après les données, pour que les règles ne rejugent pas l'historique.
            $write('DELIMITER $$');
            foreach (Sql::rows($this->pdo, 'SELECT TRIGGER_NAME AS name FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() ORDER BY EVENT_OBJECT_TABLE, ACTION_TIMING, EVENT_MANIPULATION, ACTION_ORDER') as $trigger) {
                $sql = Row::string(Sql::rows($this->pdo, 'SHOW CREATE TRIGGER `' . Row::string($trigger, 'name') . '`')[0] ?? [], 'SQL Original Statement');
                // Sans DEFINER : restaurable avec l'utilisateur d'une autre base.
                $write(preg_replace('/^CREATE DEFINER=\S+ /', 'CREATE ', $sql) . '$$');
            }
            $write("DELIMITER ;\nSET FOREIGN_KEY_CHECKS = 1;");
        } finally {
            $this->pdo->exec('ROLLBACK');
        }
    }

    /** Ne retire que nos propres archives, et jamais la dernière. */
    private function prune(DateTimeImmutable $now): void
    {
        $files = glob($this->directory . '/arbeaute-*.sql.gz') ?: [];
        sort($files);
        array_pop($files);
        $limit = $now->modify('-' . self::KEEP_DAYS . ' days')->getTimestamp();
        foreach ($files as $file) {
            if (filemtime($file) < $limit) {
                @unlink($file);
            }
        }
    }
}
