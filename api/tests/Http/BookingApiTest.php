<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Http;

use Arbeaute\Http\Session\Sessions;
use DateTimeImmutable;

/** Ports des comportements de `createPublicAppointment`, `createLateRequest` et `createPublicPackageBooking`. */
final class BookingApiTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->bookableInstitute();
    }

    public function testConfirmsABookingAndOpensTheCustomerArea(): void
    {
        $response = $this->call('POST', '/api/bookings', self::bookingBody());
        $body = self::json($response);

        self::assertSame(201, $response->getStatusCode());
        self::assertTrue(self::at($body, 'ok'));
        self::assertSame('Visage — Soin éclat', self::at($body, 'appointment.serviceLabel'));
        self::assertSame('lundi 10 août 2026 à 08:00', self::at($body, 'appointment.dateLabel'));
        self::assertSame("90\u{00A0}CHF", self::at($body, 'appointment.priceLabel'));
        self::assertSame('lea@example.ch', self::at($body, 'appointment.confirmationEmailTo'));
        self::assertStringStartsWith('BEGIN:VCALENDAR', self::str($body, 'appointment.calendar'));
        self::assertArrayHasKey(Sessions::CUSTOMER_COOKIE, $this->cookies);
        self::assertSame(['confirmed:simple'], $this->notifier->sent);
        self::assertStringContainsString('HttpOnly; SameSite=Lax', $response->getHeaderLine('Set-Cookie'));
    }

    public function testAKnownCustomerBooksWithTheAddressAlone(): void
    {
        $this->call('POST', '/api/bookings', self::bookingBody());
        $this->cookies = [];

        $response = $this->call('POST', '/api/bookings', ['firstName' => '', 'lastName' => '', 'phone' => '', 'startsAt' => '2026-08-10T07:00:00.000Z'] + self::bookingBody());

        self::assertSame(201, $response->getStatusCode());
        self::assertSame(1, $this->rowCount('appointment', "customerLastName = 'Müller' AND startsAt = '2026-08-10 07:00:00.000'"));
    }

    public function testNamesInvalidDetailsWithoutBlamingTheSlot(): void
    {
        foreach ([['email' => 'pas-une-adresse'], ['phone' => '123'], ['consent' => false], ['lastName' => '']] as $override) {
            $response = $this->call('POST', '/api/bookings', $override + self::bookingBody());
            self::assertSame(422, $response->getStatusCode());
            self::assertSame('INVALID_CUSTOMER', self::at(self::json($response), 'reason'), (string) json_encode($override));
        }
        $robot = $this->call('POST', '/api/bookings', ['website' => 'https://spam.example'] + self::bookingBody());
        self::assertSame('UNKNOWN', self::at(self::json($robot), 'reason'));
        self::assertSame(0, $this->rowCount('appointment'));
    }

    public function testExplainsThatTheSlotWasJustTaken(): void
    {
        $this->call('POST', '/api/bookings', self::bookingBody());
        $response = $this->call('POST', '/api/bookings', ['email' => 'autre@example.ch'] + self::bookingBody());

        self::assertSame(409, $response->getStatusCode());
        self::assertSame('SLOT_CONFLICT', self::at(self::json($response), 'reason'));
    }

    public function testLimitsBookingsPerAddressAndPerIp(): void
    {
        foreach (range(0, 4) as $index) {
            $this->call('POST', '/api/bookings', ['email' => "lea{$index}@example.ch", 'startsAt' => sprintf('2026-08-10T%02d:00:00.000Z', 6 + $index)] + self::bookingBody());
        }

        self::assertSame(429, $this->call('POST', '/api/bookings', ['email' => 'six@example.ch', 'startsAt' => '2026-08-10T12:00:00.000Z'] + self::bookingBody())->getStatusCode());
        self::assertSame(201, $this->call('POST', '/api/bookings', ['email' => 'six@example.ch', 'startsAt' => '2026-08-10T12:00:00.000Z'] + self::bookingBody(), ip: '198.51.100.7')->getStatusCode());
    }

    public function testSendsACustomerWithAnActivePackageToItsSessions(): void
    {
        $this->insert('package', ['id' => 'pkg', 'slug' => 'cure', 'name' => 'Cure', 'priceCents' => 30000, 'sessionCount' => 3]);
        $this->insert('package_service', ['packageId' => 'pkg', 'serviceId' => 'svc']);
        $this->call('POST', '/api/package-purchases', ['packageId' => 'pkg', 'installmentCount' => 1] + self::bookingBody());
        $this->cookies = [];

        $response = $this->call('POST', '/api/bookings', ['startsAt' => '2026-08-10T07:00:00.000Z'] + self::bookingBody());
        $body = self::json($response);

        self::assertSame('PACKAGE_AVAILABLE', self::at($body, 'reason'));
        self::assertStringStartsWith('/reservation?type=mon-forfait&utiliserForfait=', self::str($body, 'redirectPath'));
        self::assertArrayHasKey(Sessions::CUSTOMER_COOKIE, $this->cookies);
        self::assertSame(1, $this->rowCount('appointment'));
    }

    public function testSellsAPackageWithItsFirstAppointment(): void
    {
        $this->insert('package', ['id' => 'pkg', 'slug' => 'cure', 'name' => 'Cure éclat', 'priceCents' => 30000, 'sessionCount' => 3]);
        $this->insert('package_service', ['packageId' => 'pkg', 'serviceId' => 'svc']);

        $body = self::json($this->call('POST', '/api/package-purchases', ['packageId' => 'pkg', 'installmentCount' => 2] + self::bookingBody()));

        self::assertTrue(self::at($body, 'ok'));
        self::assertSame("Prix total du forfait : 300\u{00A0}CHF", self::at($body, 'appointment.priceLabel'));
        self::assertSame('Paiement en 2 fois sur place', self::at($body, 'appointment.installmentLabel'));
        self::assertSame(2, self::at($body, 'appointment.remainingCredits'));
        self::assertSame(['confirmed:package-first'], $this->notifier->sent);
        self::assertSame(422, $this->call('POST', '/api/package-purchases', ['packageId' => 'pkg', 'installmentCount' => 4] + self::bookingBody())->getStatusCode());
    }

    public function testTransmitsALateRequestWithoutBookingAnything(): void
    {
        $this->settings(['lateRequestsEnabled' => 1]);
        $this->clock->now = new DateTimeImmutable('2026-08-10T06:00:00.000Z');

        $response = $this->call('POST', '/api/late-requests', ['startsAt' => '2026-08-10T08:00:00.000Z'] + self::bookingBody());
        $body = self::json($response);

        self::assertSame(201, $response->getStatusCode());
        self::assertSame('lundi 10 août 2026 à 10:00', self::at($body, 'request.dateLabel'));
        self::assertSame('lea@example.ch', self::at($body, 'request.acknowledgementEmailTo'));
        self::assertSame(0, $this->rowCount('appointment'));

        // Le lundi suivant se réserve normalement : pas de demande pour une heure ordinaire.
        $ordinary = $this->call('POST', '/api/late-requests', ['startsAt' => '2026-08-17T06:00:00.000Z'] + self::bookingBody());
        self::assertSame('SLOT_TAKEN', self::at(self::json($ordinary), 'reason'));
    }
}
