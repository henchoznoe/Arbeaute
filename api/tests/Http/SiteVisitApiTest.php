<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Http;

use Arbeaute\Database\Sql;
use Arbeaute\Stats\SiteVisits;
use PHPUnit\Framework\Attributes\DataProvider;

/** La mesure des visites : des totaux par jour, et rien d'autre. */
final class SiteVisitApiTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo->exec('DELETE FROM site_visit');
        $this->bookableInstitute();
    }

    /** @return iterable<string, array{?string, ?string, string}> */
    public static function origins(): iterable
    {
        yield 'aucune' => [null, null, 'direct'];
        yield 'recherche Google' => ['www.google.ch', null, 'google'];
        yield 'le plus précis gagne' => ['gemini.google.com', null, 'ia'];
        yield 'Instagram dans l’app' => ['l.instagram.com', null, 'instagram'];
        yield 'imitation' => ['pasgoogle.com', null, 'autre'];
        yield 'lien posé sur la fiche' => ['www.google.com', 'fiche-google', 'fiche-google'];
        yield 'campagne inventée' => [null, 'n’importe quoi', 'direct'];
    }

    #[DataProvider('origins')]
    public function testNamesWhereAVisitComesFrom(?string $host, ?string $campaign, string $expected): void
    {
        self::assertSame($expected, SiteVisits::source($host, $campaign));
    }

    public function testCountsPagesArrivalsAndBookings(): void
    {
        self::assertSame(204, $this->call('POST', '/api/visits', ['path' => '/', 'arrival' => ['host' => 'www.google.ch']])->getStatusCode());
        $this->call('POST', '/api/visits', ['path' => '/prestations/svc/']);
        $this->call('POST', '/api/visits', ['path' => '/prestations/svc']);
        $this->call('POST', '/api/visits', ['path' => '/prestations/visage']);
        $this->call('POST', '/api/visits', ['path' => '/prestations/inventee', 'arrival' => []]);
        $this->call('POST', '/api/visits', ['booking' => true, 'arrival' => ['host' => 'www.google.ch']]);
        $this->call('POST', '/api/visits', ['booking' => true]);

        self::assertSame(204, $this->call('POST', '/api/admin/session', ['password' => 'mot-de-passe-de-test'])->getStatusCode());
        // L'institut qui regarde son site ne compte pas.
        $this->call('POST', '/api/visits', ['path' => '/']);

        $report = self::json($this->call('GET', '/api/admin/visits'));
        self::assertSame('2026-08', self::at($report, 'period'));
        self::assertSame([['source' => 'google', 'arrivals' => 1, 'bookings' => 1], ['source' => 'inconnue', 'arrivals' => 0, 'bookings' => 1]], self::at($report, 'sources'));
        self::assertSame(
            [['path' => '/prestations/svc', 'total' => 2], ['path' => '/', 'total' => 1], ['path' => '/prestations/visage', 'total' => 1]],
            self::at($report, 'pages'),
        );
        self::assertSame([], self::at(self::json($this->call('GET', '/api/admin/visits?period=2026-07')), 'sources'));
        self::assertNull(Sql::scalar($this->pdo, "SELECT MAX(label) FROM site_visit WHERE label LIKE '%203.0.113%'"));
    }
}
