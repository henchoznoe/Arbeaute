<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Database;

use Arbeaute\Database\Backup;
use Arbeaute\Database\Database;
use Arbeaute\Database\DatabaseConfig;
use Arbeaute\Database\Migrator;
use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use DateTimeImmutable;
use PDO;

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

        $file = (new Backup($this->pdo, $directory))->run(new DateTimeImmutable('2026-08-16T00:30:00Z'));

        self::assertSame(0600, fileperms($file) & 0777);
        self::assertFileDoesNotExist($old);
        self::assertFileExists($foreign);
        array_map('unlink', glob("{$directory}/*") ?: []);
        rmdir($directory);
    }

    /** Une sauvegarde ne vaut que par sa restauration : mêmes données, mêmes règles. */
    public function testRestoresIdenticalDataAndTriggers(): void
    {
        $this->bookableInstitute();
        $this->customer('cus');
        $this->appointment('rdv', '2026-08-17 06:00:00.123', '2026-08-17 06:30:00.000', ['customerId' => 'cus', 'comment' => "L’été ; \"c'est\" \\ bien 🌸;\n-- pas un commentaire\r\n$$"]);
        $directory = sys_get_temp_dir() . '/arbeaute-backup-' . bin2hex(random_bytes(4));
        $file = (new Backup($this->pdo, $directory))->run(new DateTimeImmutable('2026-08-16T00:30:00Z'));
        $dump = (string) gzdecode((string) file_get_contents($file));
        unlink($file);
        rmdir($directory);

        $config = DatabaseConfig::fromEnvironment('DB_TEST_');
        $copy = 'arbeaute_restore_test';
        $this->pdo->exec("DROP DATABASE IF EXISTS {$copy}");
        $this->pdo->exec("CREATE DATABASE {$copy}");
        try {
            $restored = Database::connect(new DatabaseConfig($config->host, $config->port, $copy, $config->user, $config->password));
            foreach (Migrator::statements($dump) as $statement) {
                $restored->exec($statement);
            }
            self::assertSame(self::state($this->pdo), self::state($restored));
            $this->expectSignal('appointment_overlap', static fn () => $restored->exec("INSERT INTO appointment (id, serviceId, serviceNameSnapshot, servicePriceCents, serviceDurationMinutes, startsAt, endsAt, occupiedStartsAt, occupiedEndsAt, customerLastName, customerSearchName, source) SELECT 'autre', serviceId, serviceNameSnapshot, servicePriceCents, serviceDurationMinutes, startsAt, endsAt, occupiedStartsAt, occupiedEndsAt, customerLastName, customerSearchName, source FROM (SELECT * FROM appointment) copie"));
        } finally {
            $this->pdo->exec("DROP DATABASE {$copy}");
        }
    }

    /** @return array<string, mixed> définition et somme de contrôle de chaque table, puis triggers */
    private static function state(PDO $pdo): array
    {
        $state = [];
        foreach (Sql::rows($pdo, 'SELECT TABLE_NAME AS name FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME') as $table) {
            $name = Row::string($table, 'name');
            $state[$name] = [Sql::rows($pdo, "SHOW CREATE TABLE `{$name}`"), Sql::rows($pdo, "CHECKSUM TABLE `{$name}`")[0]['Checksum'] ?? null];
        }
        $state['triggers'] = Sql::rows($pdo, 'SELECT TRIGGER_NAME, ACTION_ORDER, ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() ORDER BY TRIGGER_NAME');

        return $state;
    }
}
