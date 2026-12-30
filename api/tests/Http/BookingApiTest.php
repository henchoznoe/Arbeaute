<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Http;

use Arbeaute\Http\Messages;
use Arbeaute\Reservation\Realdeals;
use DateTimeImmutable;
use Psr\Http\Message\ResponseInterface;

/** Ports des comportements de `createPublicAppointment`, `createLateRequest` et `createPublicPackageBooking`. */
final class BookingApiTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->bookableInstitute();
    }

    public function testConfirmsABookingWithoutOpeningTheCustomerArea(): void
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
        self::assertSame([], $this->cookies);
        self::assertSame(['confirmed:simple'], $this->notifier->sent);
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

    /** Le même Wi-Fi sert à plusieurs personnes : la limite serrée est celle de l'adresse e-mail. */
    public function testLimitsBookingsPerAddressThenPerConnection(): void
    {
        $book = fn (string $email, string $ip = '203.0.113.5'): ResponseInterface => $this->call('POST', '/api/bookings', self::bookingBody(['email' => $email]), ip: $ip);
        for ($attempt = 0; $attempt < 5; $attempt++) {
            self::assertNotSame(429, $book('lea@example.ch')->getStatusCode());
        }

        $refused = $book('lea@example.ch', '198.51.100.7');
        self::assertSame(429, $refused->getStatusCode());
        self::assertSame('TOO_MANY', self::at(self::json($refused), 'reason'));
        self::assertSame(Messages::TOO_MANY_ATTEMPTS, self::at(self::json($refused), 'message'));

        for ($person = 0; $person < 15; $person++) {
            self::assertNotSame(429, $book("p{$person}@example.ch")->getStatusCode());
        }
        self::assertSame(429, $book('derniere@example.ch')->getStatusCode());
        self::assertNotSame(429, $book('derniere@example.ch', '198.51.100.8')->getStatusCode());
    }

    /** Une demande et un forfait refusés pour la même raison le disent aussi. */
    public function testEveryBookingPathNamesTheLimit(): void
    {
        $request = self::bookingBody(['hasRealdeals' => false]);
        $purchase = self::bookingBody(['packageId' => 'inconnu', 'installmentCount' => 1]);
        foreach ([['/api/late-requests', $request, 3], ['/api/package-purchases', $purchase, 5]] as [$path, $body, $limit]) {
            for ($attempt = 0; $attempt < $limit; $attempt++) {
                self::assertNotSame(429, $this->call('POST', $path, $body)->getStatusCode());
            }
            $refused = $this->call('POST', $path, $body);
            self::assertSame(429, $refused->getStatusCode(), $path);
            self::assertSame(Messages::TOO_MANY_ATTEMPTS, self::at(self::json($refused), 'message'), $path);
        }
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
        self::assertSame([], $this->cookies);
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
        self::assertSame('09:30', self::at($body, 'request.answerByLabel'));
        self::assertSame('lea@example.ch', self::at($body, 'request.acknowledgementEmailTo'));
        self::assertSame(0, $this->rowCount('appointment'));

        // Le lundi suivant se réserve normalement : pas de demande pour une heure ordinaire.
        $ordinary = $this->call('POST', '/api/late-requests', ['startsAt' => '2026-08-17T06:00:00.000Z'] + self::bookingBody());
        self::assertSame('SLOT_TAKEN', self::at(self::json($ordinary), 'reason'));
    }

    public function testConfirmsSeveralDatesWithOneMessage(): void
    {
        $this->service('svc2', ['categoryId' => 'cat', 'durationMinutes' => 30, 'name' => 'Épilation']);
        $body = self::visitsBody([
            self::visit('2026-08-17T06:00:00.000Z'),
            self::visit('2026-08-10T06:00:00.000Z', ['svc', 'svc2']),
        ]);

        $response = $this->call('POST', '/api/bookings', $body);
        $json = self::json($response);

        self::assertSame(201, $response->getStatusCode());
        self::assertSame('Vos 2 rendez-vous sont confirmés.', self::at($json, 'message'));
        self::assertSame('lundi 10 août 2026 à 08:00', self::at($json, 'booking.visits.0.dateLabel'));
        self::assertSame('2026-08-10T06:00:00.000Z', self::at($json, 'booking.visits.0.startsAt'));
        self::assertSame('2026-08-10T07:00:00.000Z', self::at($json, 'booking.visits.0.endsAt'));
        self::assertSame("180\u{00A0}CHF", self::at($json, 'booking.visits.0.priceLabel'));
        self::assertSame(['serviceId' => 'svc2', 'serviceLabel' => 'Visage — Épilation', 'timeLabel' => '08:30', 'priceLabel' => "90\u{00A0}CHF"], self::at($json, 'booking.visits.0.services.1'));
        self::assertSame('2026-08-17T06:00:00.000Z', self::at($json, 'booking.visits.1.startsAt'));
        self::assertSame(2, substr_count(self::str($json, 'booking.calendar'), 'BEGIN:VEVENT'));
        self::assertSame('lea@example.ch', self::at($json, 'booking.confirmationEmailTo'));
        self::assertSame([], $this->cookies);
        self::assertSame(['booking:2'], $this->notifier->sent);
    }

    public function testNamesTheDateThatWasJustTaken(): void
    {
        $this->call('POST', '/api/bookings', ['startsAt' => '2026-08-17T12:00:00.000Z'] + self::bookingBody());
        $taken = self::visit('2026-08-17T12:00:00.000Z');

        $response = $this->call('POST', '/api/bookings', self::visitsBody([self::visit('2026-08-10T06:00:00.000Z'), $taken]));
        $json = self::json($response);

        self::assertSame(409, $response->getStatusCode());
        self::assertSame('SLOT_CONFLICT', self::at($json, 'reason'));
        self::assertSame(1, self::at($json, 'visitIndex'));
        self::assertSame('Lundi 17 août à 14:00 vient d’être pris. Choisissez une autre heure, le reste est gardé.', self::at($json, 'message'));
        self::assertSame(1, $this->rowCount('appointment'));

        $alone = self::json($this->call('POST', '/api/bookings', self::visitsBody([$taken])));
        self::assertSame(Messages::SLOT_TAKEN, self::at($alone, 'message'));
        self::assertSame(0, self::at($alone, 'visitIndex'));
    }

    public function testReopensTheDateWhoseVoucherCannotBeUsed(): void
    {
        $voucher = ['startsAt' => '2026-08-17T06:00:00.000Z', 'services' => [['serviceId' => 'svc', 'hasRealdeals' => true]]];

        $response = $this->call('POST', '/api/bookings', self::visitsBody([self::visit('2026-08-10T06:00:00.000Z'), $voucher]));
        $json = self::json($response);

        self::assertSame(409, $response->getStatusCode());
        self::assertSame(['SLOT_CONFLICT', 1, Realdeals::UNAVAILABLE], [self::at($json, 'reason'), self::at($json, 'visitIndex'), self::at($json, 'message')]);
        self::assertSame(0, $this->rowCount('appointment'));
    }

    public function testNamesTheServiceCoveredByAPackage(): void
    {
        $this->service('svc2', ['categoryId' => 'cat', 'durationMinutes' => 30, 'name' => 'Épilation']);
        $this->insert('package', ['id' => 'pkg', 'slug' => 'cure', 'name' => 'Cure', 'priceCents' => 30000, 'sessionCount' => 3]);
        $this->insert('package_service', ['packageId' => 'pkg', 'serviceId' => 'svc2']);
        $this->call('POST', '/api/package-purchases', ['packageId' => 'pkg', 'serviceId' => 'svc2', 'installmentCount' => 1] + self::bookingBody());
        $this->cookies = [];

        $response = $this->call('POST', '/api/bookings', self::visitsBody([self::visit('2026-08-17T06:00:00.000Z'), self::visit('2026-08-24T06:00:00.000Z', ['svc', 'svc2'])]));
        $json = self::json($response);

        self::assertSame(409, $response->getStatusCode());
        self::assertSame(['PACKAGE_AVAILABLE', 1, 'svc2'], [self::at($json, 'reason'), self::at($json, 'visitIndex'), self::at($json, 'serviceId')]);
        self::assertSame('« Visage — Épilation » est compris dans votre forfait. Retirez-le ici, puis réservez-le avec votre forfait.', self::at($json, 'message'));
        self::assertStringContainsString('serviceId=svc2&startsAt=2026-08-24T06%3A00%3A00.000Z', self::str($json, 'redirectPath'));
        self::assertSame([], $this->cookies);
        self::assertSame(1, $this->rowCount('appointment'));

        $padded = self::json($this->call('POST', '/api/bookings', self::visitsBody([self::visit('2026-08-17T06:00:00.000Z', ['svc2 '])])));
        self::assertSame(['PACKAGE_AVAILABLE', 'svc2'], [self::at($padded, 'reason'), self::at($padded, 'serviceId')]);

        $old = self::json($this->call('POST', '/api/bookings', ['serviceId' => 'svc2', 'startsAt' => '2026-08-17T06:00:00.000Z'] + self::bookingBody()));
        $new = self::json($this->call('POST', '/api/bookings', self::visitsBody([self::visit('2026-08-17T06:00:00.000Z', ['svc2'])])));
        self::assertSame([self::at($old, 'message'), self::at($old, 'redirectPath')], [self::at($new, 'message'), self::at($new, 'redirectPath')]);
    }

    public function testRefusesTooManyOrRepeatedChoices(): void
    {
        $slot = '2026-08-10T06:00:00.000Z';
        $invalid = [
            'quatre soins' => [self::visit($slot, ['a', 'b', 'c', 'd'])],
            'doublon' => [self::visit($slot, ['svc', 'svc'])],
            'doublon à une espace près' => [self::visit($slot, ['svc', 'svc '])],
            'cinq dates' => array_fill(0, 5, self::visit($slot)),
            'aucune date' => [],
            'aucun soin' => [self::visit($slot, [])],
            'pas une liste' => 'svc',
            'dates nommées' => ['a' => self::visit($slot)],
            'date nulle' => [null],
            'heure absente' => [['services' => [['serviceId' => 'svc']]]],
            'heure illisible' => [self::visit('demain')],
            'année impossible' => [self::visit('0000-01-01T06:00:00Z')],
            'soins absents' => [['startsAt' => $slot]],
            'soin en texte' => [['startsAt' => $slot, 'services' => ['svc']]],
            'identifiant numérique' => [['startsAt' => $slot, 'services' => [['serviceId' => 1]]]],
            'bon en texte' => [['startsAt' => $slot, 'services' => [['serviceId' => 'svc', 'hasRealdeals' => 'oui']]]],
            'seconde date fautive' => [self::visit($slot), self::visit($slot, ['svc', 'svc'])],
        ];
        foreach ($invalid as $case => $visits) {
            $response = $this->call('POST', '/api/bookings', ['visits' => $visits] + self::visitsBody([]));
            self::assertSame(422, $response->getStatusCode(), $case);
            self::assertSame('UNKNOWN', self::at(self::json($response), 'reason'), $case);
        }
        self::assertSame(0, $this->rowCount('appointment'));
    }

    public function testAWholeBookingCountsAsOneAttempt(): void
    {
        $book = fn (int $hour): int => $this->call('POST', '/api/bookings', self::visitsBody([
            self::visit(sprintf('2026-08-10T%02d:00:00.000Z', $hour)),
            self::visit(sprintf('2026-08-17T%02d:00:00.000Z', $hour)),
        ]))->getStatusCode();

        foreach ([6, 7, 8, 12, 13] as $hour) {
            self::assertSame(201, $book($hour));
        }
        self::assertSame(429, $book(14));
    }

    public function testStillAcceptsTheSingleServiceForm(): void
    {
        $json = self::json($this->call('POST', '/api/bookings', self::bookingBody()));

        self::assertSame('Visage — Soin éclat', self::at($json, 'appointment.serviceLabel'));
        self::assertNull(self::at($json, 'booking'));
        self::assertSame(['confirmed:simple'], $this->notifier->sent);
    }

    /**
     * @param list<string> $serviceIds
     * @return array<string, mixed>
     */
    private static function visit(string $startsAt, array $serviceIds = ['svc']): array
    {
        return ['startsAt' => $startsAt, 'services' => array_map(static fn (string $id): array => ['serviceId' => $id, 'hasRealdeals' => false], $serviceIds)];
    }

    /**
     * La nouvelle forme : `visits` à la place du soin et de l'heure.
     *
     * @param list<array<string, mixed>> $visits
     * @return array<string, mixed>
     */
    private static function visitsBody(array $visits): array
    {
        $body = self::bookingBody(['visits' => $visits]);
        unset($body['serviceId'], $body['startsAt']);

        return $body;
    }
}
