<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Http;

use Arbeaute\Http\Session\SessionToken;
use Arbeaute\Reservation\Calendar;
use Arbeaute\Support\French;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/** Compatibilité des sessions avec la version Next.js, et mises en forme. */
final class SessionTokenTest extends TestCase
{
    /**
     * Émis par `createSessionToken` de la version Next.js (lib/core/session.ts),
     * secret « x » × 32, client `cmabc123`, version 2, 15 minutes, à 1786000000000 ms.
     */
    private const string NEXT_TOKEN = 'eyJraW5kIjoiY3VzdG9tZXIiLCJzdWJqZWN0IjoiY21hYmMxMjMiLCJ2ZXJzaW9uIjoyLCJpc3N1ZWRBdCI6MTc4NjAwMDAwMCwiZXhwaXJlc0F0IjoxNzg2MDAwOTAwfQ.wyRaDZmTQ4N-xt0pN_IbPcBPrsgaZvZtWVABdBVTzZU';

    public function testProducesExactlyTheTokenOfTheNextJsVersion(): void
    {
        self::assertSame(self::NEXT_TOKEN, SessionToken::create('customer', 'cmabc123', 2, 900, str_repeat('x', 32), 1_786_000_000_000));
    }

    public function testReadsATokenIssuedByTheNextJsVersion(): void
    {
        self::assertSame(
            ['kind' => 'customer', 'subject' => 'cmabc123', 'version' => 2, 'issuedAt' => 1_786_000_000, 'expiresAt' => 1_786_000_900],
            SessionToken::verify(self::NEXT_TOKEN, str_repeat('x', 32), 'customer', 1_786_000_100_000),
        );
    }

    public function testRejectsAnExpiredForgedOrMisdirectedToken(): void
    {
        $secret = str_repeat('x', 32);
        self::assertNull(SessionToken::verify(self::NEXT_TOKEN, $secret, 'customer', 1_786_000_900_000));
        self::assertNull(SessionToken::verify(self::NEXT_TOKEN, $secret, 'admin', 1_786_000_100_000));
        self::assertNull(SessionToken::verify(self::NEXT_TOKEN, str_repeat('y', 32), 'customer', 1_786_000_100_000));
        self::assertNull(SessionToken::verify(self::NEXT_TOKEN . 'A', $secret, 'customer', 1_786_000_100_000));
        self::assertNull(SessionToken::verify(self::NEXT_TOKEN, 'trop-court', 'customer', 1_786_000_100_000));
        // Émis dans le futur au-delà de la tolérance d'une minute.
        self::assertNull(SessionToken::verify(self::NEXT_TOKEN, $secret, 'customer', 1_785_999_000_000));
    }

    public function testFormatsPricesAndDatesTheSwissFrenchWay(): void
    {
        self::assertSame("30\u{00A0}CHF", French::price(3000));
        self::assertSame("1'250\u{00A0}CHF", French::price(125_000));
        self::assertSame("75.50\u{00A0}CHF", French::price(7550));
        self::assertSame('lundi 17 août 2026 à 14:00', French::appointmentDate(new DateTimeImmutable('2026-08-17T12:00:00Z')));
        self::assertSame('dimanche 1 mars 2026', French::longDate(new DateTimeImmutable('2026-02-28T23:30:00Z')));
        self::assertSame('Visage — Laser', French::serviceLabel('Laser', 'Visage'));
    }

    public function testFoldsCalendarLinesAt75BytesWithAccents(): void
    {
        $ics = Calendar::appointment('cid', str_repeat('Épilation définitive ', 6), new DateTimeImmutable('2026-08-10T06:00:00Z'), new DateTimeImmutable('2026-08-10T06:30:00Z'), new DateTimeImmutable('2026-08-01T00:00:00Z'));

        self::assertStringContainsString("DTSTART:20260810T060000Z\r\n", $ics);
        self::assertStringContainsString("UID:cid@arbeaute-bulle.ch\r\n", $ics);
        foreach (explode("\r\n", $ics) as $line) {
            self::assertLessThanOrEqual(75, strlen($line));
            self::assertTrue(mb_check_encoding($line, 'UTF-8'), 'Une ligne coupe un caractère accentué.');
        }
    }
}
