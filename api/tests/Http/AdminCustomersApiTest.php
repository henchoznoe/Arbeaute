<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Http;

use Arbeaute\Database\Sql;

/** Recherche, fiche cliente, forfaits vendus et séances à décider. */
final class AdminCustomersApiTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->bookableInstitute();
        $this->insert('customer', ['id' => 'lea', 'firstName' => 'Léa', 'lastName' => 'Müller', 'email' => 'lea@example.ch', 'emailNormalized' => 'lea@example.ch', 'phone' => '+41791234567', 'phoneNormalized' => '+41791234567', 'searchName' => 'lea muller']);
        $this->insert('customer', ['id' => 'zoe', 'lastName' => 'Zoe', 'email' => 'zoe@example.ch', 'emailNormalized' => 'zoe@example.ch', 'phone' => '+41790000000', 'phoneNormalized' => '+41790000000', 'searchName' => 'zoe']);
        self::assertSame(204, $this->call('POST', '/api/admin/session', ['password' => 'mot-de-passe-de-test'])->getStatusCode());
    }

    /** @param array<string, scalar|null> $overrides */
    private function appointmentFor(string $id, string $startsAt, string $endsAt, array $overrides = []): void
    {
        $this->appointment($id, $startsAt, $endsAt, array_merge([
            'customerId' => 'lea', 'customerFirstName' => 'Léa', 'customerLastName' => 'Müller', 'customerSearchName' => 'lea muller',
            'customerEmail' => 'lea@example.ch', 'customerPhone' => '+41791234567', 'serviceNameSnapshot' => 'Soin éclat',
        ], $overrides));
    }

    private function package(): void
    {
        $this->insert('package', ['id' => 'pkg', 'slug' => 'pkg', 'name' => 'Cure', 'priceCents' => 30000, 'sessionCount' => 2, 'validityMonths' => 6]);
        $this->insert('package_service', ['packageId' => 'pkg', 'serviceId' => 'svc']);
    }

    public function testSearchesAppointmentsByNameEmailOrPhone(): void
    {
        $this->appointmentFor('passe', '2026-08-01 07:00:00', '2026-08-01 07:30:00');
        $this->appointmentFor('futur', '2026-08-10 07:00:00', '2026-08-10 07:30:00');
        $this->appointment('autre', '2026-08-11 07:00:00', '2026-08-11 07:30:00');

        foreach (['mull', 'LEA@example.ch', '079 123 45 67'] as $query) {
            $body = self::json($this->call('GET', '/api/admin/search/appointments?query=' . rawurlencode($query)));
            self::assertSame(['futur', 'passe'], array_column(self::arrayAt($body, 'result.appointments'), 'id'), $query);
        }
        $filtered = self::json($this->call('GET', '/api/admin/search/appointments?from=2026-08-05&to=2026-08-10'));
        self::assertSame('1 rendez-vous trouvé.', self::at($filtered, 'message'));
        self::assertSame('Visage', self::at($filtered, 'result.appointments.0.service.category.name'));
        self::assertSame(400, $this->call('GET', '/api/admin/search/appointments?from=2026-08-10&to=2026-08-01')->getStatusCode());

        $first = self::json($this->call('GET', '/api/admin/search'));
        self::assertSame(3, self::at($first, 'appointments.totalCount'));
        self::assertSame(['svc'], array_column(self::arrayAt($first, 'services'), 'id'));
    }

    public function testSearchesCustomersAndHidesAnonymizedOnes(): void
    {
        $this->appointmentFor('rdv', '2026-08-10 07:00:00', '2026-08-10 07:30:00');
        $this->pdo->exec("UPDATE customer SET anonymizedAt = NOW(3) WHERE id = 'zoe'");

        $all = self::json($this->call('GET', '/api/admin/search/customers'));
        self::assertSame('1 client trouvé.', self::at($all, 'message'));
        self::assertSame(1, self::at($all, 'result.customers.0._count.appointments'));
        self::assertSame(0, self::at(self::json($this->call('GET', '/api/admin/search/customers?query=zoe')), 'result.totalCount'));
        self::assertSame(404, $this->call('GET', '/api/admin/customers/zoe')->getStatusCode());
    }

    public function testReadsTheProfileWithVisitsAndUsualCare(): void
    {
        $this->appointmentFor('h1', '2026-08-01 07:00:00', '2026-08-01 07:30:00');
        $this->appointmentFor('h2', '2026-08-03 07:00:00', '2026-08-03 07:30:00');
        $this->appointmentFor('absent', '2026-08-04 07:00:00', '2026-08-04 07:30:00', ['status' => 'NO_SHOW']);
        $this->appointmentFor('futur', '2026-08-10 07:00:00', '2026-08-10 07:30:00');
        $this->package();

        $body = self::json($this->call('GET', '/api/admin/customers/lea'));
        self::assertSame(['futur'], array_column(self::arrayAt($body, 'profile.upcoming'), 'id'));
        self::assertSame(['absent', 'h2', 'h1'], array_column(self::arrayAt($body, 'profile.history'), 'id'));
        self::assertSame(4, self::at($body, 'profile.totalAppointments'));
        self::assertSame(2, self::at($body, 'profile.totalVisits'));
        self::assertSame(1, self::at($body, 'profile.statusCounts.NO_SHOW'));
        self::assertSame('Visage — Soin éclat', self::at($body, 'profile.usualServiceLabel'));
        self::assertSame([['id' => 'pkg', 'name' => 'Cure']], self::at($body, 'packageTemplates'));
    }

    public function testSavingTheProfileRealignsUpcomingAppointmentsOnly(): void
    {
        $this->appointmentFor('passe', '2026-08-01 07:00:00', '2026-08-01 07:30:00');
        $this->appointmentFor('futur', '2026-08-10 07:00:00', '2026-08-10 07:30:00');

        $saved = self::json($this->call('POST', '/api/admin/customers/lea', ['firstName' => 'Léa', 'lastName' => 'Muller', 'email' => 'lea.muller@example.ch', 'phone' => '079 123 45 67', 'internalNote' => 'Peau sensible']));
        self::assertSame('Client enregistré. Son rendez-vous à venir porte les nouvelles coordonnées ; les rendez-vous passés gardent celles d’alors.', self::at($saved, 'message'));
        self::assertSame('lea.muller@example.ch', Sql::scalar($this->pdo, "SELECT customerEmail FROM appointment WHERE id = 'futur'"));
        self::assertSame('lea@example.ch', Sql::scalar($this->pdo, "SELECT customerEmail FROM appointment WHERE id = 'passe'"));
        self::assertSame(2, Sql::int($this->pdo, "SELECT identityVersion FROM customer WHERE id = 'lea'"));

        $conflict = self::json($this->call('POST', '/api/admin/customers/lea', ['lastName' => 'Muller', 'email' => 'zoe@example.ch', 'phone' => '079 123 45 67']));
        self::assertStringContainsString('déjà celle d’un autre client', self::str($conflict, 'message'));
    }

    public function testOpensAPackageAttachesSessionsAndDecidesAnAbsence(): void
    {
        $this->package();
        $this->appointmentFor('a', '2026-08-10 07:00:00', '2026-08-10 07:30:00');
        $this->appointmentFor('b', '2026-08-17 07:00:00', '2026-08-17 07:30:00');

        $id = self::str(self::json($this->call('POST', '/api/admin/customers/lea/packages', ['packageId' => 'pkg', 'installmentCount' => 2])), 'id');
        $detail = self::json($this->call('GET', "/api/admin/customer-packages/{$id}"));
        self::assertSame(['a', 'b'], array_column(self::arrayAt($detail, 'item.candidates'), 'id'));
        self::assertNull(self::at($detail, 'item.expiresAt'));

        self::assertTrue(self::at(self::json($this->call('POST', "/api/admin/customer-packages/{$id}/attach", ['appointmentIds' => ['a', 'b']])), 'ok'));
        $attached = self::json($this->call('GET', "/api/admin/customer-packages/{$id}"));
        self::assertCount(2, self::arrayAt($attached, 'item.sessions'));
        self::assertSame('2027-02-10T07:00:00.000Z', self::at($attached, 'item.expiresAt'));
        self::assertSame(409, $this->call('POST', "/api/admin/customer-packages/{$id}/cancel")->getStatusCode());

        // Une absence attend le choix d'Arzu, puis la séance est rendue.
        $this->call('POST', '/api/admin/appointments/a/status', ['targetStatus' => 'NO_SHOW']);
        $credits = self::json($this->call('GET', '/api/admin/package-credits'));
        self::assertSame('Cure', self::at($credits, 'sessions.0.packageNameSnapshot'));
        $sessionId = self::str($credits, 'sessions.0.id');
        self::assertTrue(self::at(self::json($this->call('POST', "/api/admin/package-sessions/{$sessionId}/decision", ['decision' => 'RETURNED'])), 'ok'));
        self::assertSame(409, $this->call('POST', "/api/admin/package-sessions/{$sessionId}/decision", ['decision' => 'COUNTED'])->getStatusCode());

        $bSession = self::str(Sql::rows($this->pdo, "SELECT id FROM package_session WHERE appointmentId = 'b'")[0] ?? [], 'id');
        self::assertTrue(self::at(self::json($this->call('POST', "/api/admin/package-sessions/{$bSession}/detach")), 'ok'));
        self::assertTrue(self::at(self::json($this->call('POST', "/api/admin/customer-packages/{$id}/installments", ['installmentCount' => 3])), 'ok'));
        self::assertTrue(self::at(self::json($this->call('POST', "/api/admin/customer-packages/{$id}/cancel")), 'ok'));
        self::assertSame('CANCELLED', Sql::scalar($this->pdo, "SELECT status FROM customer_package WHERE id = '{$id}'"));
    }

    public function testExtendsAPackageOnlyForward(): void
    {
        $this->package();
        $this->appointmentFor('a', '2026-08-10 07:00:00', '2026-08-10 07:30:00');
        $id = self::str(self::json($this->call('POST', '/api/admin/customers/lea/packages', ['packageId' => 'pkg', 'installmentCount' => 1])), 'id');
        self::assertSame(409, $this->call('POST', "/api/admin/customer-packages/{$id}/extend", ['expiresOn' => '2027-06-30'])->getStatusCode());

        $this->call('POST', "/api/admin/customer-packages/{$id}/attach", ['appointmentIds' => ['a']]);
        self::assertSame(409, $this->call('POST', "/api/admin/customer-packages/{$id}/extend", ['expiresOn' => '2027-01-31'])->getStatusCode());
        self::assertTrue(self::at(self::json($this->call('POST', "/api/admin/customer-packages/{$id}/extend", ['expiresOn' => '2027-06-30'])), 'ok'));
        self::assertSame('2027-06-30T21:59:59.999Z', self::at(self::json($this->call('GET', "/api/admin/customer-packages/{$id}")), 'item.expiresAt'));
    }
}
