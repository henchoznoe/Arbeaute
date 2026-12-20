<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Http;

use Arbeaute\Http\Session\Sessions;
use Arbeaute\Http\Session\SessionToken;
use Arbeaute\Reservation\LocalTime;
use DateTimeImmutable;

/** « Mes rendez-vous » : connexion par adresse ou par lien, déplacement, annulation, retrait. */
final class CustomerApiTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->bookableInstitute();
    }

    /** @return array<string, mixed> */
    private function bookThenForgetSession(string $startsAt = '2026-08-10T06:00:00.000Z'): array
    {
        $body = self::json($this->call('POST', '/api/bookings', ['startsAt' => $startsAt] + self::bookingBody()));
        $this->cookies = [];

        return $body;
    }

    public function testOpensTheAreaWithAKnownAddressOnly(): void
    {
        $this->bookThenForgetSession();

        $unknown = $this->call('POST', '/api/session', ['email' => 'inconnue@example.ch']);
        self::assertSame(401, $unknown->getStatusCode());
        self::assertArrayNotHasKey(Sessions::CUSTOMER_COOKIE, $this->cookies);

        self::assertSame(200, $this->call('POST', '/api/session', ['email' => 'LEA@example.ch ', 'website' => ''])->getStatusCode());
        $dashboard = self::json($this->call('GET', '/api/me'));
        self::assertSame('Müller', self::at($dashboard, 'customer.lastName'));
        self::assertCount(1, (self::arrayAt($dashboard, 'upcoming')));
        self::assertSame('UPCOMING', self::at($dashboard, 'upcoming.0.state'));
        self::assertTrue(self::at($dashboard, 'upcoming.0.canChange'));
        self::assertSame('/reservation?service=svc', self::at($dashboard, 'upcoming.0.bookingPath'));

        self::assertSame(204, $this->call('DELETE', '/api/session')->getStatusCode());
        self::assertSame(401, $this->call('GET', '/api/me')->getStatusCode());
    }

    public function testTheEmailLinkOpensTheAreaThenDropsTheAddressFromTheUrl(): void
    {
        $this->bookThenForgetSession();

        $response = $this->call('GET', '/mes-rendez-vous/connexion?email=lea%40example.ch', sameOrigin: false);
        self::assertSame(302, $response->getStatusCode());
        self::assertSame('/mes-rendez-vous', $response->getHeaderLine('Location'));
        self::assertSame('no-referrer', $response->getHeaderLine('Referrer-Policy'));
        self::assertArrayHasKey(Sessions::CUSTOMER_COOKIE, $this->cookies);

        $this->cookies = [];
        self::assertSame('/mes-rendez-vous?error=invalid', $this->call('GET', '/mes-rendez-vous/connexion?email=inconnue%40example.ch', sameOrigin: false)->getHeaderLine('Location'));
    }

    public function testASessionDiesWhenTheAddressOrPhoneChanges(): void
    {
        $this->call('POST', '/api/bookings', self::bookingBody());
        $this->pdo->exec("UPDATE customer SET phoneNormalized = '+41790000000'");

        self::assertSame(401, $this->call('GET', '/api/me')->getStatusCode());
    }

    public function testASessionLastsFifteenMinutes(): void
    {
        $this->call('POST', '/api/bookings', self::bookingBody());
        $this->clock->now = $this->clock->now->modify('+15 minutes');

        self::assertSame(401, $this->call('GET', '/api/me')->getStatusCode());
    }

    public function testMovesAnAppointmentWithinTheBookableHours(): void
    {
        $this->call('POST', '/api/bookings', self::bookingBody());
        $id = self::str($this->dashboard(), 'upcoming.0.id');

        $days = self::arrayAt(self::json($this->call('GET', "/api/me/appointments/{$id}/availability?from=2026-08-10")), 'days');
        self::assertSame('08:00', self::at($days, '2026-08-10.slots.0.label'));

        $moved = self::json($this->call('POST', "/api/me/appointments/{$id}/move", ['startsAt' => '2026-08-10T12:00:00.000Z']));
        self::assertTrue(self::at($moved, 'ok'));
        self::assertSame('lea@example.ch', self::at($moved, 'notifiedEmail'));
        self::assertSame('2026-08-10T12:00:00.000Z', self::at($this->dashboard(), 'upcoming.0.startsAt'));

        $invalid = $this->call('POST', "/api/me/appointments/{$id}/move", ['startsAt' => 'demain']);
        self::assertSame(422, $invalid->getStatusCode());
    }

    public function testCancelsUntil24HoursBeforeThenRefuses(): void
    {
        $this->call('POST', '/api/bookings', self::bookingBody());
        $id = self::str($this->dashboard(), 'upcoming.0.id');

        $this->clock->now = new DateTimeImmutable('2026-08-09T06:00:00.000Z');
        $this->call('POST', '/api/session', ['email' => 'lea@example.ch']);
        $late = $this->call('POST', "/api/me/appointments/{$id}/cancel");
        self::assertSame(409, $late->getStatusCode());

        $this->clock->now = new DateTimeImmutable('2026-08-09T05:00:00.000Z');
        $this->call('POST', '/api/session', ['email' => 'lea@example.ch']);
        self::assertTrue(self::at(self::json($this->call('POST', "/api/me/appointments/{$id}/cancel")), 'ok'));
        self::assertSame('CANCELLED', self::at($this->dashboard(), 'history.0.state'));
    }

    public function testCannotTouchSomeoneElsesAppointment(): void
    {
        $this->call('POST', '/api/bookings', self::bookingBody());
        $id = self::str($this->dashboard(), 'upcoming.0.id');
        $this->cookies = [];
        $this->call('POST', '/api/bookings', ['email' => 'autre@example.ch', 'startsAt' => '2026-08-10T12:00:00.000Z'] + self::bookingBody());

        self::assertSame(409, $this->call('POST', "/api/me/appointments/{$id}/cancel")->getStatusCode());
        self::assertSame([], self::at(self::json($this->call('GET', "/api/me/appointments/{$id}/availability?from=2026-08-10")), 'days'));
    }

    public function testWithdrawsAPendingRequest(): void
    {
        $this->settings(['lateRequestsEnabled' => 1]);
        $this->clock->now = new DateTimeImmutable('2026-08-10T06:00:00.000Z');
        $this->call('POST', '/api/late-requests', ['startsAt' => '2026-08-10T08:00:00.000Z'] + self::bookingBody());
        $requestId = self::str($this->dashboard(), 'pendingRequests.0.id');

        self::assertTrue(self::at(self::json($this->call('POST', "/api/me/late-requests/{$requestId}/withdraw")), 'ok'));
        self::assertSame(409, $this->call('POST', "/api/me/late-requests/{$requestId}/withdraw")->getStatusCode());
        self::assertSame([], self::at($this->dashboard(), 'pendingRequests'));
    }

    public function testBooksANewSessionOfAnOpenPackage(): void
    {
        $this->insert('package', ['id' => 'pkg', 'slug' => 'cure', 'name' => 'Cure éclat', 'priceCents' => 30000, 'sessionCount' => 3]);
        $this->insert('package_service', ['packageId' => 'pkg', 'serviceId' => 'svc']);
        $this->call('POST', '/api/package-purchases', ['packageId' => 'pkg', 'installmentCount' => 1] + self::bookingBody());
        $packageId = self::str($this->dashboard(), 'packages.0.id');

        $body = self::json($this->call('POST', '/api/me/package-sessions', [
            'customerPackageId' => $packageId, 'serviceId' => 'svc', 'startsAt' => '2026-08-10T07:00:00.000Z', 'consent' => true,
        ]));

        self::assertTrue(self::at($body, 'ok'));
        self::assertSame('Inclus dans le forfait', self::at($body, 'appointment.priceLabel'));
        self::assertSame(1, self::at($body, 'appointment.remainingCredits'));
        $dashboard = $this->dashboard();
        self::assertSame("Prix total du forfait : 300\u{00A0}CHF · paiement en une fois sur place", self::at($dashboard, 'upcoming.0.priceLabel'));
        self::assertSame('Séance incluse dans Cure éclat', self::at($dashboard, 'upcoming.1.priceLabel'));
        self::assertSame('Valable jusqu’au mardi 10 août 2027', self::at($dashboard, 'packages.0.validityLabel'));
    }

    public function testAcceptsTheCookieOfASessionOpenedByTheNextJsVersion(): void
    {
        $this->customer('cus', 'lea@example.ch');
        $this->cookies[Sessions::CUSTOMER_COOKIE] = SessionToken::create('customer', 'cus', 1, 900, self::SECRET, LocalTime::toMilliseconds($this->clock->now()));

        self::assertSame(200, $this->call('GET', '/api/me')->getStatusCode());
    }

    /** @return array<string, mixed> */
    private function dashboard(): array
    {
        return self::json($this->call('GET', '/api/me'));
    }
}
