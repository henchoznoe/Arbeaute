<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Http;

use Arbeaute\Database\Sql;

/** Qui rappeler, et deux fiches réunies en une. Dimanche 9 août 2026. */
final class AdminRecontactApiTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->bookableInstitute();
        $this->customer('lea', 'lea@example.ch');
        $this->customer('zoe', 'zoe@example.ch');
        self::assertSame(204, $this->call('POST', '/api/admin/session', ['password' => 'mot-de-passe-de-test'])->getStatusCode());
    }

    private function package(string $customerId, string $validityStartsAt): void
    {
        $this->insert('customer_package', ['id' => 'cp', 'customerId' => $customerId, 'packageNameSnapshot' => 'Cure', 'packagePriceCents' => 30000, 'sessionCountSnapshot' => 2, 'validityMonthsSnapshot' => 6, 'installmentCount' => 1, 'validityStartsAt' => $validityStartsAt]);
        $this->insert('customer_package_service', ['customerPackageId' => 'cp', 'serviceId' => 'svc']);
    }

    /** @return list<mixed> */
    private function away(): array
    {
        return array_column(self::arrayAt(self::json($this->call('GET', '/api/admin/recontact')), 'away'), 'id');
    }

    public function testListsWhoHasNotComeBackForThreeMonths(): void
    {
        $this->appointment('ancien', '2026-04-01 07:00:00', '2026-04-01 08:00:00', ['customerId' => 'lea']);
        $this->appointment('recent', '2026-07-01 07:00:00', '2026-07-01 08:00:00', ['customerId' => 'zoe']);
        self::assertSame(['lea'], $this->away());

        // Rappelée : elle quitte la liste, et revient si c'était une erreur.
        $this->call('POST', '/api/admin/customers/lea/recontacted', ['done' => true]);
        self::assertSame([], $this->away());
        $this->call('POST', '/api/admin/customers/lea/recontacted', ['done' => false]);
        self::assertSame(['lea'], $this->away());

        // Un rendez-vous annulé ne compte pas, un rendez-vous prévu si.
        $this->appointment('annule', '2026-08-20 07:00:00', '2026-08-20 08:00:00', ['customerId' => 'lea', 'status' => 'CANCELLED']);
        self::assertSame(['lea'], $this->away());
        $this->appointment('prevu', '2026-08-21 07:00:00', '2026-08-21 08:00:00', ['customerId' => 'lea']);
        self::assertSame([], $this->away());
    }

    public function testListsPackagesThatEndWithSessionsLeft(): void
    {
        $this->package('lea', '2026-03-15 08:00:00');
        $packages = self::arrayAt(self::json($this->call('GET', '/api/admin/recontact')), 'packages');
        self::assertSame([2], array_column($packages, 'remaining'));

        $this->pdo->exec("UPDATE customer_package SET sessionCountSnapshot = 1");
        $this->appointment('seance', '2026-03-15 08:00:00', '2026-03-15 09:00:00', ['customerId' => 'lea']);
        $this->insert('package_session', ['id' => 'ps', 'customerPackageId' => 'cp', 'appointmentId' => 'seance']);
        self::assertSame([], self::at(self::json($this->call('GET', '/api/admin/recontact')), 'packages'));
    }

    public function testMergesTwoRecordsOfTheSamePerson(): void
    {
        $this->package('zoe', '2026-07-01 08:00:00');
        $this->pdo->exec("UPDATE customer SET allergies = 'Latex', remindersEnabled = 0, firstSeenAt = '2024-01-01' WHERE id = 'zoe'");
        $this->pdo->exec("UPDATE customer SET allergies = 'Nickel' WHERE id = 'lea'");
        $zoe = ['customerId' => 'zoe', 'customerEmail' => 'zoe@example.ch'];
        $this->appointment('passe', '2026-07-01 08:00:00', '2026-07-01 09:00:00', $zoe);
        $this->insert('package_session', ['id' => 'ps', 'customerPackageId' => 'cp', 'appointmentId' => 'passe']);
        $this->appointment('futur', '2026-08-10 07:00:00', '2026-08-10 08:00:00', $zoe);
        $this->insert('email_delivery', ['id' => 'mail', 'kind' => 'BOOKING_CONFIRMATION', 'status' => 'SENT', 'recipient' => 'zoe@example.ch', 'subject' => 'Sujet', 'customerId' => 'zoe']);

        // Même numéro : la fiche propose l'autre.
        self::assertSame(['zoe'], array_column(self::arrayAt(self::json($this->call('GET', '/api/admin/customers/lea')), 'lookalikes'), 'id'));

        $response = $this->call('POST', '/api/admin/customers/lea/merge', ['otherId' => 'zoe']);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame('Les deux fiches n’en font plus qu’une. 2 rendez-vous ont été repris.', self::at(self::json($response), 'message'));
        self::assertSame(0, $this->rowCount('customer', "id = 'zoe'"));
        self::assertSame(2, $this->rowCount('appointment', "customerId = 'lea'"));
        self::assertSame('zoe@example.ch', Sql::scalar($this->pdo, "SELECT customerEmail FROM appointment WHERE id = 'passe'"));
        self::assertSame('lea@example.ch', Sql::scalar($this->pdo, "SELECT customerEmail FROM appointment WHERE id = 'futur'"));
        self::assertSame(1, $this->rowCount('customer_package', "customerId = 'lea'"));
        self::assertSame(1, $this->rowCount('email_delivery', "customerId = 'lea'"));
        self::assertSame(1, $this->rowCount('customer', "id = 'lea' AND allergies = 'Nickel\nLatex' AND remindersEnabled = 0 AND firstSeenAt = '2024-01-01'"));
        self::assertSame(1, $this->rowCount('audit_event', "action = 'MERGED' AND entityId = 'lea'"));
    }

    public function testRefusesToMergeAMissingOrIdenticalRecord(): void
    {
        self::assertSame(409, $this->call('POST', '/api/admin/customers/lea/merge', ['otherId' => 'lea'])->getStatusCode());
        self::assertSame(409, $this->call('POST', '/api/admin/customers/lea/merge', ['otherId' => 'inconnue'])->getStatusCode());
        self::assertSame(2, $this->rowCount('customer'));
    }
}
