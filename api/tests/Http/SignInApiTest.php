<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Http;

use Arbeaute\Http\Session\Sessions;
use Arbeaute\Http\Session\SessionToken;
use Arbeaute\Reservation\LocalTime;
use Psr\Http\Message\ResponseInterface;

/** Ouvrir « Mes rendez-vous » : un code reçu par e-mail, ou le lien personnel d'un message. */
final class SignInApiTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->bookableInstitute();
        $this->customer('cus', 'lea@example.ch');
    }

    private function ask(string $email = 'lea@example.ch', string $ip = '203.0.113.5'): ResponseInterface
    {
        return $this->call('POST', '/api/session/code', ['email' => $email, 'website' => ''], ip: $ip);
    }

    private function enter(string $code, string $email = 'lea@example.ch', string $ip = '203.0.113.5'): ResponseInterface
    {
        return $this->call('POST', '/api/session', ['email' => $email, 'code' => $code], ip: $ip);
    }

    /** Un code à six chiffres qui n'est pas le bon. */
    private function wrongCode(): string
    {
        return $this->notifier->loginCode === '000000' ? '111111' : '000000';
    }

    public function testTheAddressAloneOpensNothing(): void
    {
        self::assertSame(401, $this->call('POST', '/api/session', ['email' => 'lea@example.ch', 'website' => ''])->getStatusCode());
        self::assertSame(200, $this->ask()->getStatusCode());
        self::assertSame([], $this->cookies);
        self::assertSame(401, $this->call('GET', '/api/me')->getStatusCode());
    }

    public function testTheCodeOpensTheAreaOnceForThirtyDays(): void
    {
        $this->ask('LEA@example.ch ');
        $code = $this->notifier->loginCode;
        self::assertMatchesRegularExpression('/^\d{6}$/', $code);
        // Lisible par personne dans la base.
        self::assertSame(0, $this->rowCount('login_code', "codeHash LIKE '%{$code}%'"));

        // Recopié avec une espace, comme beaucoup le font.
        $opened = $this->enter(substr($code, 0, 3) . ' ' . substr($code, 3));
        self::assertSame(200, $opened->getStatusCode(), (string) $opened->getBody());
        self::assertStringContainsString('Max-Age=2592000', $opened->getHeaderLine('Set-Cookie'));
        self::assertSame(200, $this->call('GET', '/api/me')->getStatusCode());

        $this->cookies = [];
        self::assertSame(401, $this->enter($code)->getStatusCode());
    }

    public function testACodeExpiresAndANewOneReplacesIt(): void
    {
        $this->ask();
        $first = $this->notifier->loginCode;
        $this->clock->now = $this->clock->now->modify('+15 minutes');
        self::assertSame('CODE_EXPIRED', self::at(self::json($this->enter($first)), 'reason'));

        $this->ask();
        $second = $this->notifier->loginCode;
        if ($first !== $second) {
            self::assertSame('CODE_WRONG', self::at(self::json($this->enter($first)), 'reason'));
        }
        self::assertSame(200, $this->enter($second)->getStatusCode());
    }

    public function testFiveWrongCodesBurnTheRightOne(): void
    {
        $this->ask();
        $wrong = $this->wrongCode();
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            self::assertSame('CODE_WRONG', self::at(self::json($this->enter($wrong)), 'reason'));
        }

        self::assertSame('CODE_EXPIRED', self::at(self::json($this->enter($this->notifier->loginCode)), 'reason'));
        self::assertSame([], $this->cookies);
    }

    public function testACodeOnlyOpensItsOwnArea(): void
    {
        $this->customer('autre', 'zoe@example.ch');
        $this->ask('zoe@example.ch');
        $zoe = $this->notifier->loginCode;
        $this->ask();

        if ($zoe !== $this->notifier->loginCode) {
            self::assertSame(401, $this->enter($zoe)->getStatusCode());
        }
        self::assertSame(200, $this->enter($zoe, 'zoe@example.ch')->getStatusCode());
    }

    public function testSaysWhenTheAddressIsUnknown(): void
    {
        $response = $this->ask('inconnue@example.ch');

        self::assertSame(401, $response->getStatusCode());
        self::assertSame('UNKNOWN_EMAIL', self::at(self::json($response), 'reason'));
        self::assertSame('', $this->notifier->loginCode);
    }

    /** Personne ne doit pouvoir remplir la boîte de quelqu'un. */
    public function testLimitsTheCodesPerPerson(): void
    {
        for ($hour = 0; $hour < 2; $hour++) {
            for ($sent = 0; $sent < 5; $sent++) {
                self::assertSame(200, $this->ask(ip: "203.0.113.{$hour}{$sent}")->getStatusCode());
            }
            self::assertSame(429, $this->ask(ip: '203.0.113.99')->getStatusCode());
            $this->clock->now = $this->clock->now->modify('+1 hour');
        }
        // Dix dans la journée : l'heure suivante n'en rend pas cinq de plus.
        self::assertSame(429, $this->ask(ip: '203.0.113.98')->getStatusCode());
        $this->customer('autre', 'zoe@example.ch');
        self::assertSame(200, $this->ask('zoe@example.ch')->getStatusCode());
    }

    /** Un seul appareil ne peut pas épuiser les envois de tout le monde. */
    public function testLimitsTheCodesPerDevice(): void
    {
        $refused = 0;
        for ($index = 0; $index < 40; $index++) {
            $this->customer("c{$index}", "c{$index}@example.ch");
            $refused += $this->ask("c{$index}@example.ch", '198.51.100.7')->getStatusCode() === 429 ? 1 : 0;
            // Assez lent pour échapper à la limite du quart d'heure.
            $this->clock->now = $this->clock->now->modify('+2 minutes');
        }

        self::assertSame(10, $refused);
        self::assertSame(200, $this->ask()->getStatusCode());
    }

    /** Quatre cinquièmes de la limite d'envoi : le reste va aux confirmations. */
    public function testServesMoreThanFiftyPeopleADayThenSaysNoCodeCanLeave(): void
    {
        for ($index = 0; $index < 80; $index++) {
            $this->customer("c{$index}", "c{$index}@example.ch");
            self::assertSame(200, $this->ask("c{$index}@example.ch", "198.51.100.{$index}")->getStatusCode());
        }

        // Cette personne n'a rien fait de trop : on ne lui parle pas d'essais.
        $response = $this->ask(ip: '192.0.2.1');
        self::assertSame(503, $response->getStatusCode());
        self::assertSame('UNAVAILABLE', self::at(self::json($response), 'reason'));
    }

    private function link(string $subject = 'cus', int $version = 1, string $kind = 'customer-link', int $ttl = 3600): string
    {
        return '/mes-rendez-vous/connexion?jeton=' . rawurlencode(SessionToken::create($kind, $subject, $version, $ttl, self::SECRET, LocalTime::toMilliseconds($this->clock->now())));
    }

    public function testThePersonalLinkOpensTheAreaThenLeavesTheUrl(): void
    {
        $response = $this->call('GET', $this->link(), sameOrigin: false);

        self::assertSame(302, $response->getStatusCode());
        self::assertSame('/mes-rendez-vous', $response->getHeaderLine('Location'));
        self::assertSame('no-referrer', $response->getHeaderLine('Referrer-Policy'));
        self::assertSame(200, $this->call('GET', '/api/me')->getStatusCode());
    }

    public function testRefusesOldForgedOrExpiredLinks(): void
    {
        $expired = $this->link(ttl: 60);
        $this->clock->now = $this->clock->now->modify('+61 seconds');
        $links = [
            'adresse seule, comme avant' => '/mes-rendez-vous/connexion?email=lea%40example.ch',
            'expiré' => $expired,
            'adresse changée depuis' => $this->link(version: 2),
            'falsifié' => $this->link() . 'x',
            'autre usage du même secret' => $this->link(kind: 'customer'),
            'vide' => '/mes-rendez-vous/connexion',
        ];
        foreach ($links as $case => $link) {
            self::assertSame('/mes-rendez-vous?error=lien', $this->call('GET', $link, sameOrigin: false)->getHeaderLine('Location'), $case);
        }
        self::assertSame([], $this->cookies);

        // Et le jeton d'un lien n'est pas une session.
        $this->cookies[Sessions::CUSTOMER_COOKIE] = SessionToken::create('customer-link', 'cus', 1, 3600, self::SECRET, LocalTime::toMilliseconds($this->clock->now()));
        self::assertSame(401, $this->call('GET', '/api/me')->getStatusCode());
    }

    /** Réserver avec l'adresse d'une autre ne donne ni son espace, ni sa fiche. */
    public function testABookingNeverOpensNorChangesSomeoneElsesRecord(): void
    {
        $response = $this->call('POST', '/api/bookings', ['firstName' => 'Mallory', 'lastName' => 'Intruse', 'phone' => '079 999 99 99'] + self::bookingBody());

        self::assertSame(201, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame([], $this->cookies);
        self::assertSame(1, $this->rowCount('customer', "id = 'cus' AND firstName IS NULL AND lastName = 'Dupont' AND phoneNormalized = '+41790000000' AND identityVersion = 1"));
        // Le rendez-vous garde ce qui a été saisi : Arzu sait qui elle attend.
        self::assertSame(1, $this->rowCount('appointment', "customerId = 'cus' AND customerLastName = 'Intruse'"));

        // Une adresse encore inconnue non plus : sa propriétaire n'est peut-être pas celle qui réserve.
        $this->call('POST', '/api/bookings', ['email' => 'nouvelle@example.ch', 'startsAt' => '2026-08-10T12:00:00.000Z'] + self::bookingBody());
        self::assertSame([], $this->cookies);
    }
}
