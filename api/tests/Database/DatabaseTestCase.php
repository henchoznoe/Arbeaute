<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Database;

use Arbeaute\Database\Database;
use Arbeaute\Database\DatabaseConfig;
use Arbeaute\Database\Migrator;
use Arbeaute\Env;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;

/**
 * Base des tests qui exercent MariaDB pour de vrai : triggers, verrous,
 * contraintes. La base `DB_TEST_NAME` est recréée et migrée une fois par
 * lancement, puis vidée entre deux tests.
 */
abstract class DatabaseTestCase extends TestCase
{
    private static ?PDO $shared = null;

    protected PDO $pdo;

    public static function connection(): PDO
    {
        if (self::$shared !== null) {
            return self::$shared;
        }

        $name = Env::get('DB_TEST_NAME');
        if ($name === null || preg_match('/_test$/', $name) !== 1) {
            self::markTestSkipped('DB_TEST_NAME absent (ou ne finissant pas par _test) : tests de base ignorés.');
        }

        $config = DatabaseConfig::fromEnvironment('DB_TEST_');
        $server = new PDO(sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $config->host, $config->port), $config->user, $config->password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        $server->exec("DROP DATABASE IF EXISTS `{$name}`");
        $server->exec("CREATE DATABASE `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_uca1400_ai_ci");

        $pdo = Database::connect($config);
        (new Migrator($pdo, dirname(__DIR__, 2) . '/migrations'))->run();

        return self::$shared = $pdo;
    }

    protected function setUp(): void
    {
        $this->pdo = self::connection();
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach (['package_session', 'customer_package_service', 'customer_package', 'appointment_request', 'appointment_activity', 'email_delivery', 'appointment', 'customer', 'package_service', 'package', 'service', 'service_category', 'weekly_availability', 'availability_exception', 'rate_limit_bucket'] as $table) {
            $this->pdo->exec("DELETE FROM {$table}");
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    /** Code d'erreur métier levé par un trigger (`SIGNAL ... MESSAGE_TEXT`). */
    protected function expectSignal(string $code, callable $write): void
    {
        try {
            $write();
        } catch (PDOException $exception) {
            self::assertSame('45000', $exception->getCode(), $exception->getMessage());
            self::assertStringContainsString($code, $exception->getMessage());

            return;
        }
        self::fail("Le trigger aurait dû refuser l'écriture avec {$code}.");
    }

    /** @param array<string, scalar|null> $values */
    protected function insert(string $table, array $values): void
    {
        $columns = implode(', ', array_keys($values));
        $placeholders = implode(', ', array_fill(0, count($values), '?'));
        $this->pdo->prepare("INSERT INTO {$table} ({$columns}) VALUES ({$placeholders})")->execute(array_values($values));
    }

    protected function service(string $id = 'svc'): string
    {
        $this->insert('service', ['id' => $id, 'slug' => $id, 'name' => 'Soin ' . $id, 'durationMinutes' => 60, 'priceCents' => 9000]);

        return $id;
    }

    protected function customer(string $id = 'cus', string $email = 'cliente@example.ch'): string
    {
        $this->insert('customer', ['id' => $id, 'lastName' => 'Dupont', 'email' => $email, 'emailNormalized' => $email, 'phone' => '079 000 00 00', 'phoneNormalized' => '+41790000000', 'searchName' => 'dupont']);

        return $id;
    }

    /** @param array<string, scalar|null> $overrides */
    protected function appointment(string $id, string $startsAt, string $endsAt, array $overrides = []): void
    {
        $this->insert('appointment', array_merge([
            'id' => $id,
            'serviceId' => 'svc',
            'customerId' => null,
            'serviceNameSnapshot' => 'Soin',
            'servicePriceCents' => 9000,
            'serviceDurationMinutes' => 60,
            'startsAt' => $startsAt,
            'endsAt' => $endsAt,
            'occupiedStartsAt' => $startsAt,
            'occupiedEndsAt' => $endsAt,
            'customerLastName' => 'Dupont',
            'customerSearchName' => 'dupont',
            'source' => 'PUBLIC',
        ], $overrides));
    }
}
