<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Reservation;

use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Reservation\Customers;
use Arbeaute\Tests\Database\DatabaseTestCase;

/** Port de `tests/reservation/customers.test.ts`, contre MariaDB. */
final class CustomersTest extends DatabaseTestCase
{
    /** @return list<array<string, mixed>> */
    private function auditRows(): array
    {
        return Sql::rows($this->pdo, "SELECT actorType, actorId, action, changes FROM audit_event WHERE entityType = 'CUSTOMER' ORDER BY createdAt, id");
    }

    public function testKeysTheRecordOnTheNormalizedEmailAlone(): void
    {
        $first = Customers::upsert($this->pdo, 'Léa', 'Müller', ' LEA@Example.ch ', '079 123 45 67');
        $second = Customers::upsert($this->pdo, 'Léa', 'Müller', 'lea@example.ch', '079 123 45 67');

        self::assertSame($first->id, $second->id);
        self::assertSame('lea@example.ch', $first->email);
        self::assertSame('+41791234567', $first->phone);
        self::assertSame(1, $this->rowCount('customer'));
    }

    public function testFollowsThePersonWhenOnlyThePhoneChanged(): void
    {
        $first = Customers::upsert($this->pdo, 'Léa', 'Müller', 'lea@example.ch', '079 123 45 67');
        $second = Customers::upsert($this->pdo, 'Léa', 'Müller', 'lea@example.ch', '+33 6 12 34 56 78');

        self::assertSame($first->id, $second->id);
        self::assertSame('+33612345678', $second->phone);
        // Le trigger ferme les sessions ouvertes avec l'ancien numéro.
        self::assertSame(2, $second->identityVersion);
    }

    public function testAuditsAFirstBookingAsACreation(): void
    {
        $customer = Customers::upsert($this->pdo, 'Léa', 'Müller', 'lea@example.ch', '079 123 45 67');

        $rows = $this->auditRows();
        self::assertCount(1, $rows);
        self::assertSame(['CUSTOMER', $customer->id, 'CREATED', null], [Row::string($rows[0], 'actorType'), Row::string($rows[0], 'actorId'), Row::string($rows[0], 'action'), Row::nullableString($rows[0], 'changes')]);
    }

    public function testAnnouncesNoChangeWhenTheDetailsAreIdentical(): void
    {
        Customers::upsert($this->pdo, 'Léa', 'Müller', 'lea@example.ch', '079 123 45 67');
        Customers::upsert($this->pdo, 'Léa', 'Müller', 'lea@example.ch', '079 123 45 67');

        self::assertCount(1, $this->auditRows());
    }

    public function testAttributesChangesMadeByArzuWithoutCopyingTheDetails(): void
    {
        Customers::upsert($this->pdo, 'Léa', 'Müller', 'lea@example.ch', '079 123 45 67');
        Customers::upsert($this->pdo, 'Léa', 'Martin', 'lea@example.ch', '079 765 43 21', 'ADMIN');

        $update = $this->auditRows()[1];
        self::assertSame(['ADMIN', 'admin', 'UPDATED'], [Row::string($update, 'actorType'), Row::string($update, 'actorId'), Row::string($update, 'action')]);
        self::assertSame('{"before":{},"after":{"nameChanged":true,"phoneChanged":true}}', Row::string($update, 'changes'));
    }

    public function testRejectsASessionWhoseIdentityVersionIsObsolete(): void
    {
        $customer = Customers::upsert($this->pdo, 'Léa', 'Müller', 'lea@example.ch', '079 123 45 67');

        self::assertNotNull(Customers::findForSession($this->pdo, $customer->id, 1));
        self::assertNull(Customers::findForSession($this->pdo, $customer->id, 2));

        $this->pdo->exec("UPDATE customer SET anonymizedAt = CURRENT_TIMESTAMP(3) WHERE id = '{$customer->id}'");
        self::assertNull(Customers::findForSession($this->pdo, $customer->id, 1));
    }
}
