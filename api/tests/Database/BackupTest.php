<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Database;

use Arbeaute\Database\Backup;
use Arbeaute\Database\DatabaseConfig;
use DateTimeImmutable;

/** La sauvegarde de la nuit : archive complète, privée, quatorze jours. */
final class BackupTest extends DatabaseTestCase
{
    public function testDumpsTheWholeSchemaPrivatelyAndPrunesOldArchives(): void
    {
        $directory = sys_get_temp_dir() . '/arbeaute-backup-' . bin2hex(random_bytes(4));
        mkdir($directory, 0700);
        $old = "{$directory}/arbeaute-2026-07-01-020000.sql.gz";
        file_put_contents($old, 'ancienne');
        touch($old, (new DateTimeImmutable('2026-07-01'))->getTimestamp());
        $foreign = "{$directory}/autre.txt";
        file_put_contents($foreign, 'à garder');

        try {
            $file = (new Backup(DatabaseConfig::fromEnvironment('DB_TEST_'), $directory))->run(new DateTimeImmutable('2026-08-16T00:30:00Z'));
        } catch (\RuntimeException $exception) {
            self::markTestSkipped('Client MariaDB absent : ' . $exception->getMessage());
        }

        self::assertSame(0600, fileperms($file) & 0777);
        $dump = (string) gzdecode((string) file_get_contents($file));
        self::assertStringContainsString('CREATE TABLE `appointment`', $dump);
        self::assertStringContainsString('appointment_overlap', $dump);
        self::assertStringContainsString('INSERT INTO `schema_migrations`', $dump);
        self::assertFileDoesNotExist($old);
        self::assertFileExists($foreign);
        array_map('unlink', glob("{$directory}/*") ?: []);
        rmdir($directory);
    }
}
