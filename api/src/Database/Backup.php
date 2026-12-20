<?php

declare(strict_types=1);

namespace Arbeaute\Database;

use DateTimeImmutable;
use RuntimeException;

/**
 * La sauvegarde de la nuit, à la place de `scripts/backup-local.sh` : un
 * `mysqldump` compressé dans un dossier privé, hors de `public_html`, gardé
 * quatorze jours. Les sauvegardes de Hostinger restent un second filet.
 *
 * Le mot de passe passe par un fichier d'options temporaire (droits 600),
 * jamais par la ligne de commande, que `ps` montrerait.
 */
final readonly class Backup
{
    public const int KEEP_DAYS = 14;

    public function __construct(private DatabaseConfig $database, private string $directory)
    {
    }

    /** @return string le fichier écrit */
    public function run(DateTimeImmutable $now): string
    {
        if (!function_exists('proc_open')) {
            throw new RuntimeException('proc_open est désactivé : la sauvegarde ne peut pas lancer mysqldump.');
        }
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            throw new RuntimeException("Dossier de sauvegarde impossible à créer : {$this->directory}");
        }
        $options = tempnam(sys_get_temp_dir(), 'arbeaute-dump');
        if ($options === false) {
            throw new RuntimeException('Fichier d’options temporaire impossible à créer.');
        }
        chmod($options, 0600);
        file_put_contents($options, sprintf("[client]\nhost=%s\nport=%d\nuser=%s\npassword=\"%s\"\n", $this->database->host, $this->database->port, $this->database->user, addcslashes($this->database->password, '"\\')));
        $target = sprintf('%s/arbeaute-%s.sql.gz', $this->directory, $now->format('Y-m-d-His'));
        $partial = $target . '.partial';
        try {
            // --single-transaction : une copie cohérente sans bloquer les réservations ;
            // --no-tablespaces : le compte mutualisé n'a pas le droit PROCESS.
            $command = [self::dumper(), '--defaults-extra-file=' . $options, '--single-transaction', '--no-tablespaces', '--triggers', '--default-character-set=utf8mb4', $this->database->name];
            $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            if (!is_resource($process)) {
                throw new RuntimeException('mysqldump n’a pas pu être lancé.');
            }
            $gzip = gzopen($partial, 'wb6');
            if ($gzip === false) {
                throw new RuntimeException("Écriture impossible : {$partial}");
            }
            while (!feof($pipes[1])) {
                $chunk = fread($pipes[1], 1 << 16);
                if ($chunk !== false && $chunk !== '') {
                    gzwrite($gzip, $chunk);
                }
            }
            gzclose($gzip);
            $errors = (string) stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $code = proc_close($process);
            if ($code !== 0) {
                throw new RuntimeException('mysqldump a échoué (' . $code . ') : ' . trim($errors));
            }
            chmod($partial, 0600);
            rename($partial, $target);
        } finally {
            @unlink($options);
            if (is_file($partial)) {
                @unlink($partial);
            }
        }
        $this->prune($now);

        return $target;
    }

    /** `mariadb-dump` sur les MariaDB récents, `mysqldump` ailleurs (Hostinger). */
    private static function dumper(): string
    {
        foreach (['mariadb-dump', 'mysqldump'] as $binary) {
            foreach (explode(PATH_SEPARATOR, (string) getenv('PATH') ?: '/usr/bin:/bin') as $directory) {
                if (is_executable("{$directory}/{$binary}")) {
                    return "{$directory}/{$binary}";
                }
            }
        }
        throw new RuntimeException('Ni mariadb-dump ni mysqldump n’est installé.');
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
