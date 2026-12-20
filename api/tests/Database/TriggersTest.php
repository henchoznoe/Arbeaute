<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Database;

use Arbeaute\Database\Sql;

/**
 * Les garde-fous que PostgreSQL tenait par contrainte et par trigger, rejoués
 * sur MariaDB. Ils doivent refuser l'écriture même quand le code PHP se trompe.
 */
final class TriggersTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->service();
    }

    public function testTwoConfirmedAppointmentsCannotOverlap(): void
    {
        $this->appointment('a1', '2026-08-10 06:00:00', '2026-08-10 07:00:00');

        $this->expectSignal('appointment_overlap', fn () => $this->appointment('a2', '2026-08-10 06:30:00', '2026-08-10 07:30:00'));
    }

    public function testPreparationAndCleanupCountInTheOverlap(): void
    {
        $this->appointment('a1', '2026-08-10 06:00:00', '2026-08-10 07:00:00', ['occupiedEndsAt' => '2026-08-10 07:15:00', 'cleanupMinutes' => 15]);

        $this->expectSignal('appointment_overlap', fn () => $this->appointment('a2', '2026-08-10 07:00:00', '2026-08-10 08:00:00'));
    }

    public function testBackToBackCancelledAndAssumedOverlapsAreAllowed(): void
    {
        $this->appointment('a1', '2026-08-10 06:00:00', '2026-08-10 07:00:00');
        $this->appointment('a2', '2026-08-10 07:00:00', '2026-08-10 08:00:00');
        $this->appointment('a3', '2026-08-10 06:30:00', '2026-08-10 07:30:00', ['status' => 'CANCELLED']);
        $this->appointment('a4', '2026-08-10 06:30:00', '2026-08-10 07:30:00', ['allowsOverlap' => 1]);

        self::assertSame(4, Sql::int($this->pdo, 'SELECT COUNT(*) FROM appointment'));
    }

    public function testMovingOrRestoringIntoAnOccupiedSlotIsRefused(): void
    {
        $this->appointment('a1', '2026-08-10 06:00:00', '2026-08-10 07:00:00');
        $this->appointment('a2', '2026-08-10 08:00:00', '2026-08-10 09:00:00');
        $this->appointment('a3', '2026-08-10 06:00:00', '2026-08-10 07:00:00', ['status' => 'CANCELLED']);

        $this->expectSignal('appointment_overlap', fn () => $this->pdo->exec(
            "UPDATE appointment SET startsAt = '2026-08-10 06:30:00', endsAt = '2026-08-10 07:30:00', occupiedStartsAt = '2026-08-10 06:30:00', occupiedEndsAt = '2026-08-10 07:30:00' WHERE id = 'a2'",
        ));
        $this->expectSignal('appointment_overlap', fn () => $this->pdo->exec("UPDATE appointment SET status = 'CONFIRMED' WHERE id = 'a3'"));
    }

    public function testEditingANoteOnAnAssumedOverlapStillWorks(): void
    {
        $this->appointment('a1', '2026-08-10 06:00:00', '2026-08-10 07:00:00');
        $this->appointment('a2', '2026-08-10 06:30:00', '2026-08-10 07:30:00', ['allowsOverlap' => 1]);

        $this->pdo->exec("UPDATE appointment SET comment = 'Pose en parallèle' WHERE id = 'a2'");
        $this->expectSignal('appointment_overlap', fn () => $this->pdo->exec("UPDATE appointment SET allowsOverlap = 0 WHERE id = 'a2'"));
    }

    public function testChangingTheAddressOrPhoneClosesOpenSessions(): void
    {
        $this->customer();
        $version = fn (): int => Sql::int($this->pdo, "SELECT identityVersion FROM customer WHERE id = 'cus'");

        $this->pdo->exec("UPDATE customer SET firstName = 'Léa' WHERE id = 'cus'");
        self::assertSame(1, $version());
        $this->pdo->exec("UPDATE customer SET emailNormalized = 'autre@example.ch' WHERE id = 'cus'");
        self::assertSame(2, $version());
        $this->pdo->exec("UPDATE customer SET phoneNormalized = '+41791111111' WHERE id = 'cus'");
        self::assertSame(3, $version());
    }

    public function testTheAuditJournalIsAppendOnly(): void
    {
        $this->insert('audit_event', ['id' => 'ev1', 'actorType' => 'ADMIN', 'actorId' => 'admin', 'entityType' => 'SERVICE', 'entityId' => 'svc', 'action' => 'CREATED']);

        $this->expectSignal('audit_event_append_only', fn () => $this->pdo->exec("UPDATE audit_event SET entityLabel = 'x' WHERE id = 'ev1'"));
        $this->expectSignal('audit_event_append_only', fn () => $this->pdo->exec("DELETE FROM audit_event WHERE id = 'ev1'"));
    }

    private function soldPackage(int $sessions = 2, string $status = 'ACTIVE', ?string $expiresAt = null): void
    {
        $this->customer();
        $this->insert('customer_package', ['id' => 'cp', 'customerId' => 'cus', 'packageNameSnapshot' => 'Forfait', 'packagePriceCents' => 30000, 'sessionCountSnapshot' => $sessions, 'validityMonthsSnapshot' => 12, 'installmentCount' => 1, 'status' => $status, 'expiresAtOverride' => $expiresAt]);
        $this->insert('customer_package_service', ['customerPackageId' => 'cp', 'serviceId' => 'svc']);
    }

    private function session(string $id, string $appointmentId, string $state = 'COUNTED'): void
    {
        $this->insert('package_session', ['id' => $id, 'customerPackageId' => 'cp', 'appointmentId' => $appointmentId, 'creditState' => $state]);
    }

    public function testAPackageSessionConsumesOneOfTheSoldCredits(): void
    {
        $this->soldPackage(sessions: 2);
        foreach (['a1' => '06', 'a2' => '08', 'a3' => '10'] as $id => $hour) {
            $this->appointment($id, "2026-08-10 {$hour}:00:00", "2026-08-10 {$hour}:59:00", ['customerId' => 'cus']);
        }
        $this->session('s1', 'a1');
        $this->session('s2', 'a2');

        $this->expectSignal('customer_package_no_credit', fn () => $this->session('s3', 'a3'));
        // Une séance rendue ne consomme rien.
        $this->session('s3', 'a3', 'RETURNED');
    }

    public function testAPackageOnlyCoversItsOwnerItsServicesAndItsValidity(): void
    {
        $this->soldPackage(expiresAt: '2026-09-01 00:00:00');
        $this->customer('other', 'autre@example.ch');
        $this->insert('service', ['id' => 'svc2', 'slug' => 'svc2', 'name' => 'Autre soin', 'durationMinutes' => 30, 'priceCents' => 5000]);
        $this->appointment('mine', '2026-08-10 06:00:00', '2026-08-10 07:00:00', ['customerId' => 'cus']);
        $this->appointment('theirs', '2026-08-11 06:00:00', '2026-08-11 07:00:00', ['customerId' => 'other']);
        $this->appointment('wrong', '2026-08-12 06:00:00', '2026-08-12 07:00:00', ['customerId' => 'cus', 'serviceId' => 'svc2']);
        $this->appointment('late', '2026-09-02 06:00:00', '2026-09-02 07:00:00', ['customerId' => 'cus']);

        $this->expectSignal('customer_package_other_customer', fn () => $this->session('s1', 'theirs'));
        $this->expectSignal('customer_package_service_not_allowed', fn () => $this->session('s2', 'wrong'));
        $this->expectSignal('customer_package_expired', fn () => $this->session('s3', 'late'));
        $this->session('s4', 'mine');

        // Une fois rattachée, la séance ne sort pas du contrat par un déplacement.
        $this->expectSignal('customer_package_expired', fn () => $this->pdo->exec(
            "UPDATE appointment SET startsAt = '2026-09-03 06:00:00', endsAt = '2026-09-03 07:00:00', occupiedStartsAt = '2026-09-03 06:00:00', occupiedEndsAt = '2026-09-03 07:00:00' WHERE id = 'mine'",
        ));
        $this->expectSignal('customer_package_other_customer', fn () => $this->pdo->exec("UPDATE appointment SET customerId = 'other' WHERE id = 'mine'"));
    }

    public function testACancelledPackageAcceptsNoNewSession(): void
    {
        $this->soldPackage(status: 'CANCELLED');
        $this->appointment('a1', '2026-08-10 06:00:00', '2026-08-10 07:00:00', ['customerId' => 'cus']);

        $this->expectSignal('customer_package_inactive', fn () => $this->session('s1', 'a1'));
    }
}
