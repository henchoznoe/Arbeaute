<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Http;

use Arbeaute\Http\Middleware\SameOrigin;
use Slim\Psr7\Factory\ServerRequestFactory;

/** Catalogue, créneaux, contrôle d'origine et reconnaissance d'adresse. */
final class PublicApiTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->bookableInstitute();
    }

    public function testServesTheCatalogueTheBuildPrerenders(): void
    {
        $this->service('hidden', ['categoryId' => 'cat', 'isVisible' => 0, 'realdealsValidUntil' => '2026-09-30']);
        $catalog = self::json($this->call('GET', '/api/public/catalog'));

        self::assertSame('Visage', self::at($catalog, 'categories.0.name'));
        self::assertSame(['svc'], array_column(self::arrayAt($catalog, 'categories.0.services'), 'id'));
        // Ordre alphabétique français : « Soin éclat » avant « Soin hidden ».
        self::assertSame(['svc', 'hidden'], array_column(self::arrayAt($catalog, 'bookableServices'), 'id'));
        self::assertSame(['svc'], array_column(self::arrayAt($catalog, 'sitemap'), 'slug'));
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
