<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Http;

use Arbeaute\Http\Middleware\SameOrigin;
use Arbeaute\Tests\Support\FixedClock;
use DateTimeImmutable;
use Slim\Psr7\Factory\ServerRequestFactory;

/** Catalogue, créneaux, contrôle d'origine et reconnaissance d'adresse. */
final class PublicApiTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->bookableInstitute();
        $this->service('sourcils', ['categoryId' => 'cat', 'durationMinutes' => 60, 'preparationMinutes' => 10]);
    }

    public function testServesTheCatalogueTheBuildPrerenders(): void
    {
        $this->service('hidden', ['categoryId' => 'cat', 'isVisible' => 0, 'realdealsValidUntil' => '2026-09-30']);
        $catalog = self::json($this->call('GET', '/api/public/catalog'));

        self::assertSame('Visage', self::at($catalog, 'categories.0.name'));
        self::assertSame(['svc', 'sourcils'], array_column(self::arrayAt($catalog, 'categories.0.services'), 'id'));
        // Ordre alphabétique français : « Soin éclat » avant « Soin hidden ».
        self::assertSame(['svc', 'hidden', 'sourcils'], array_column(self::arrayAt($catalog, 'bookableServices'), 'id'));
        self::assertSame(['sourcils', 'svc'], array_column(self::arrayAt($catalog, 'sitemap'), 'slug'));
        self::assertSame(['min' => '2026-08-09', 'max' => '2026-11-09', 'minBookingNoticeLabel' => '12 heures', 'bookingHorizonLabel' => '3 mois', 'customerChangeCutoffLabel' => '24 heures', 'lateRequestsEnabled' => false, 'emailsEnabled' => false], self::at($catalog, 'booking'));
        self::assertSame('Lundi', self::at($catalog, 'openingHours.0.day'));
    }

    public function testLoadsThreeWeeksAroundTheDisplayedOne(): void
    {
        $response = $this->call('GET', '/api/availability?serviceId=svc&from=2026-08-10');
        $days = self::arrayAt(self::json($response), 'days');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertCount(21, $days);
        self::assertSame('2026-08-03', array_key_first($days));
        self::assertSame('AVAILABLE', self::at($days, '2026-08-10.state'));
        self::assertSame(['startsAt' => '2026-08-10T06:00:00.000Z', 'label' => '08:00', 'state' => 'OPEN'], self::at($days, '2026-08-10.slots.0'));
    }

    public function testFindsTheNextSlotAndIgnoresAMalformedQuery(): void
    {
        self::assertSame('2026-08-10', self::at(self::json($this->call('GET', '/api/availability/next?serviceId=svc&from=2026-08-09')), 'next.dateKey'));
        self::assertNull(self::at(self::json($this->call('GET', '/api/availability/next?serviceId=svc&from=demain')), 'next'));
        self::assertSame([], self::at(self::json($this->call('GET', '/api/availability?serviceId=svc&from=2026-02-30')), 'days'));
    }

    public function testOffersOnlyStartsWhereEveryServiceFitsInARow(): void
    {
        $body = self::json($this->call('GET', '/api/availability?services=svc,sourcils&from=2026-08-10'));
        $labels = array_column(self::arrayAt($body, 'days.2026-08-10.slots'), 'label');
        self::assertContains('09:45', $labels); // 100 min : finit à 11:25
        self::assertNotContains('10:00', $labels); // enjamberait la pause de 11:30
        self::assertSame([0, 40], self::at($body, 'visit.offsets'));
        self::assertSame(100, self::at($body, 'visit.durationMinutes'));
    }

    public function testHidesHoursTakenByAnotherChosenDate(): void
    {
        $body = self::json($this->call('GET', '/api/availability?services=svc&from=2026-08-10&busy=2026-08-10T07:00:00.000Z~svc'));
        $labels = array_column(self::arrayAt($body, 'days.2026-08-10.slots'), 'label');
        self::assertContains('08:30', $labels);
        self::assertNotContains('08:45', $labels);
        self::assertNotContains('09:15', $labels);
        self::assertContains('09:30', $labels);
    }

    public function testCountsSetUpTimeAndHiddenVoucherServicesOfAChosenDate(): void
    {
        $this->service('deal', ['categoryId' => 'cat', 'durationMinutes' => 30, 'isVisible' => 0, 'realdealsValidUntil' => '2026-09-30']);
        // 08:45 à Bulle : installation dès 08:35, puis le bon masqué jusqu'à 10:15.
        $body = self::json($this->call('GET', '/api/availability?services=svc&from=2026-08-10&busy=2026-08-10T06:45:00.000Z~sourcils.deal'));
        $labels = array_column(self::arrayAt($body, 'days.2026-08-10.slots'), 'label');
        self::assertContains('08:00', $labels);
        self::assertNotContains('08:15', $labels);
        self::assertNotContains('10:00', $labels);
        self::assertContains('10:15', $labels);
        $next = self::json($this->call('GET', '/api/availability/next?services=sourcils&from=2026-08-10&busy=2026-08-10T06:45:00.000Z~sourcils.deal'));
        self::assertSame('2026-08-10T08:30:00.000Z', self::at($next, 'next.slot.startsAt'));
    }

    public function testStopsAtTheVoucherExpiringFirst(): void
    {
        $this->service('deal', ['categoryId' => 'cat', 'durationMinutes' => 30, 'isVisible' => 0, 'realdealsValidUntil' => '2026-08-10']);
        $days = self::arrayAt(self::json($this->call('GET', '/api/availability?services=svc,deal&vouchers=deal&from=2026-08-10')), 'days');

        self::assertSame('AVAILABLE', self::at($days, '2026-08-10.state'));
        self::assertSame('CLOSED', self::at($days, '2026-08-17.state'));
    }

    public function testNeverOffersOnRequestHoursForSeveralServicesOrDates(): void
    {
        $this->settings(['lateRequestsEnabled' => 1]);
        $this->clock = new FixedClock(new DateTimeImmutable('2026-08-10T00:00:00.000Z'));
        $states = fn (string $query): array => array_column(self::arrayAt(self::json($this->call('GET', "/api/availability?from=2026-08-10&{$query}")), 'days.2026-08-10.slots'), 'state');

        self::assertContains('ON_REQUEST', $states('services=svc'));
        foreach (['services=svc,sourcils', 'services=svc&busy=2026-08-17T06:00:00.000Z~svc'] as $query) {
            self::assertContains('OPEN', $states($query));
            self::assertNotContains('ON_REQUEST', $states($query));
        }
    }

    public function testRefusesUnbookableOrMalformedChoices(): void
    {
        $this->service('old', ['categoryId' => 'cat', 'isArchived' => 1]);
        // Courts et réservables : à quatre, seul leur nombre peut les refuser.
        foreach (['court1', 'court2', 'court3', 'court4'] as $id) {
            $this->service($id, ['categoryId' => 'cat', 'durationMinutes' => 15]);
        }
        foreach (['court1,court2,court3', 'court4'] as $services) {
            self::assertNotSame([], self::arrayAt(self::json($this->call('GET', "/api/availability?from=2026-08-10&services={$services}")), 'days.2026-08-10.slots'));
        }
        $queries = [
            'services=svc,old',
            'services=svc,svc',
            'services=court1,court2,court3,court4',
            'services=',
            'services[]=svc',
            'services=svc&vouchers=svc',
            'services=svc&busy=demain~svc',
            'services=svc&busy=2026-08-10T07:00:00.000Z',
            'services=svc&busy=2026-08-10T07:00:00.000Z~old',
            'services=svc&busy=' . implode(',', array_fill(0, 4, '2026-08-10T07:00:00.000Z~svc')),
        ];
        foreach ($queries as $query) {
            $response = $this->call('GET', "/api/availability?from=2026-08-10&{$query}");
            self::assertSame(200, $response->getStatusCode(), $query);
            self::assertSame([], self::at(self::json($response), 'days'), $query);
            self::assertNull(self::at(self::json($this->call('GET', "/api/availability/next?from=2026-08-10&{$query}")), 'next'), $query);
        }
    }

    public function testRefusesAWriteThatDoesNotComeFromTheSite(): void
    {
        $response = $this->call('POST', '/api/bookings', self::bookingBody(), sameOrigin: false);

        self::assertSame(403, $response->getStatusCode());
        self::assertSame(0, $this->rowCount('appointment'));
    }

    public function testComparesTheOriginPortToo(): void
    {
        $factory = new ServerRequestFactory();
        $local = $factory->createServerRequest('POST', 'http://localhost:8081/api/bookings');

        self::assertTrue(SameOrigin::isSameOrigin($local->withHeader('Origin', 'http://localhost:8081')));
        self::assertFalse(SameOrigin::isSameOrigin($local->withHeader('Origin', 'http://localhost:5173')));
        self::assertFalse(SameOrigin::isSameOrigin($local->withHeader('Origin', 'http://ailleurs.example:8081')));
        self::assertFalse(SameOrigin::isSameOrigin($local));
    }

    public function testTellsOnlyWhetherAnAddressIsKnown(): void
    {
        $this->customer('cus', 'lea@example.ch');

        self::assertSame(['known' => true], self::json($this->call('POST', '/api/customers/lookup', ['email' => ' LEA@example.ch'])));
        self::assertSame(['known' => false], self::json($this->call('POST', '/api/customers/lookup', ['email' => 'inconnue@example.ch'])));
        self::assertSame(['known' => false], self::json($this->call('POST', '/api/customers/lookup', ['email' => 'pas-une-adresse'])));
    }

    public function testTheSiteKeepsWorkingWithoutAnyRoute(): void
    {
        self::assertSame(404, $this->call('GET', '/api/inconnue')->getStatusCode());
    }
}
