<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Http;

use Arbeaute\Admin\AdminSignIns;
use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Http\Session\Sessions;
use Arbeaute\Http\Session\SessionToken;
use Arbeaute\Reservation\LocalTime;
use DateTimeImmutable;

/** Arzu et Noé : chacun son mot de passe, son prénom dans l'historique, ses connexions. */
final class AdminAccountsApiTest extends ApiTestCase
{
    private const string IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 Version/18.1 Mobile/15E148 Safari/604.1';

    protected function setUp(): void
    {
        parent::setUp();
        $this->bookableInstitute();
    }

    /** @param 'arzu'|'noe' $account */
    private function signInAs(string $account, string $userAgent = ''): void
    {
        $this->cookies = [];
        self::assertSame(204, $this->call('POST', '/api/admin/session', self::credentials($account), userAgent: $userAgent)->getStatusCode());
    }

    /** @return list<string> l'auteur de chaque ligne du journal, dans l'ordre d'écriture */
    private function actors(): array
    {
        return array_map(static fn (array $row): string => Row::string($row, 'actorId'), Sql::rows($this->pdo, "SELECT actorId FROM audit_event WHERE actorType = 'ADMIN' ORDER BY createdAt, id"));
    }

    /** @return array<mixed> */
    private function history(string $query): array
    {
        return self::arrayAt(self::json($this->call('GET', "/api/admin/activity?{$query}")), 'rows');
    }

    public function testEachPersonEntersWithTheirOwnPasswordOnly(): void
    {
        foreach (['arzu', 'noe'] as $account) {
            $this->signInAs($account);
            self::assertSame($account, self::at(self::json($this->call('GET', '/api/admin/session')), 'account'));
        }

        $this->cookies = [];
        foreach ([
            ['account' => 'arzu', 'password' => self::PASSWORDS['noe']],
            ['account' => 'noe', 'password' => self::PASSWORDS['arzu']],
            ['account' => 'admin', 'password' => self::PASSWORDS['arzu']],
            ['password' => self::PASSWORDS['arzu']],
        ] as $index => $body) {
            $response = $this->call('POST', '/api/admin/session', $body, ip: "198.51.100.{$index}");
            self::assertSame(401, $response->getStatusCode());
            self::assertSame('Connexion impossible. Vérifiez le prénom et le mot de passe, ou réessayez plus tard.', self::at(self::json($response), 'message'));
        }
        self::assertArrayNotHasKey(Sessions::ADMIN_COOKIE, $this->cookies);
    }

    public function testAMissingPasswordClosesOnlyThatAccess(): void
    {
        $this->passwords['noe'] = '';

        self::assertSame(401, $this->call('POST', '/api/admin/session', ['account' => 'noe', 'password' => ''])->getStatusCode());
        self::assertSame(204, $this->call('POST', '/api/admin/session', self::credentials())->getStatusCode());
    }

    public function testANewPasswordClosesTheSessionsOfThatPersonOnly(): void
    {
        $this->signInAs('arzu');
        $arzu = $this->cookies;
        $this->signInAs('noe');
        $noe = $this->cookies;

        $this->passwords['arzu'] = 'un-tout-nouveau-mot-de-passe';

        $this->cookies = $arzu;
        self::assertSame(401, $this->call('GET', '/api/admin/session')->getStatusCode());
        $this->cookies = $noe;
        self::assertSame(200, $this->call('GET', '/api/admin/session')->getStatusCode());

        // Accès retiré : la session ouverte ne survit pas.
        $this->passwords['noe'] = '';
        self::assertSame(401, $this->call('GET', '/api/admin/session')->getStatusCode());
    }

    public function testTheSharedSessionOfBeforeIsRefused(): void
    {
        $this->cookies = [Sessions::ADMIN_COOKIE => SessionToken::create('admin', 'admin', 1, 3600, self::SECRET, LocalTime::toMilliseconds($this->clock->now()))];

        self::assertSame(401, $this->call('GET', '/api/admin/session')->getStatusCode());
    }

    public function testEveryKindOfActionCarriesTheRightName(): void
    {
        $this->signInAs('arzu');
        self::assertSame(200, $this->call('POST', '/api/admin/settings/agenda', ['visibleDays' => ['1', '2', '3']])->getStatusCode());
        self::assertSame(200, $this->call('GET', '/api/admin/exports/customers')->getStatusCode());
        $this->clock->now = new DateTimeImmutable('2026-08-09T00:01:00.000Z');
        $this->signInAs('noe');
        self::assertSame(200, $this->call('POST', '/api/admin/service-categories', ['name' => 'Massages', 'description' => '', 'color' => '#aabbcc'])->getStatusCode());
        self::assertSame(200, $this->call('GET', '/api/admin/exports/catalog')->getStatusCode());

        $actors = $this->actors();
        sort($actors);
        self::assertSame(['arzu', 'arzu', 'noe', 'noe'], $actors);
        self::assertCount(2, array_filter($this->history('actor=noe'), static fn (mixed $row): bool => self::at($row, 'event') !== null));
        self::assertSame('arzu', self::at($this->history('actor=arzu&topic=exports'), '0.event.actorId'));
    }

    public function testAVisitorAfterArzuIsNotArzu(): void
    {
        $this->signInAs('arzu');
        $this->call('POST', '/api/admin/settings/agenda', ['visibleDays' => ['1', '2']]);
        $this->cookies = [];
        self::assertSame(201, $this->call('POST', '/api/bookings', self::bookingBody())->getStatusCode());

        self::assertSame(['arzu'], $this->actors());
        self::assertSame(0, $this->rowCount('audit_event', "actorType = 'CUSTOMER' AND actorId IN ('arzu', 'noe', 'admin')"));
    }

    public function testLinesOfBeforeStayWithoutAName(): void
    {
        $this->insert('audit_event', ['id' => 'avant', 'actorType' => 'ADMIN', 'actorId' => 'admin', 'entityType' => 'BOOKING_SETTINGS', 'entityId' => 'default', 'action' => 'UPDATED']);
        $this->signInAs('arzu');

        self::assertSame('admin', self::at($this->history('topic=settings'), '0.event.actorId'));
        self::assertSame([], $this->history('topic=settings&actor=arzu'));
        // Une adresse d'avant montre tout.
        self::assertCount(1, $this->history('topic=settings&actor=institute'));
    }

    public function testNotesSignInsAndSignOutsWithTheDevice(): void
    {
        $this->signInAs('noe', self::IPHONE);
        $this->clock->now = new DateTimeImmutable('2026-08-09T00:05:00.000Z');
        self::assertSame(204, $this->call('DELETE', '/api/admin/session', userAgent: self::IPHONE)->getStatusCode());
        // Sans session, il n'y a personne à noter.
        self::assertSame(204, $this->call('DELETE', '/api/admin/session')->getStatusCode());
        $this->clock->now = new DateTimeImmutable('2026-08-09T00:06:00.000Z');
        $this->signInAs('arzu');

        $rows = $this->history('topic=connections');
        self::assertSame(
            [['arzu', 'SIGNED_IN', null], ['noe', 'SIGNED_OUT', 'iPhone'], ['noe', 'SIGNED_IN', 'iPhone']],
            array_map(static fn (mixed $row): array => [self::at($row, 'signIn.account'), self::at($row, 'signIn.outcome'), self::at($row, 'signIn.device')], $rows),
        );
        self::assertCount(2, $this->history('topic=connections&actor=noe'));
        self::assertCount(3, $this->history('topic=all'));
        self::assertSame([], $this->history('actor=site'));
        self::assertSame([], $this->history('q=noe'));
    }

    public function testGroupsFailedAttempts(): void
    {
        for ($attempt = 0; $attempt < 7; $attempt++) {
            $this->call('POST', '/api/admin/session', ['account' => 'arzu', 'password' => 'mauvais']);
        }
        $this->clock->now = new DateTimeImmutable('2026-08-09T00:20:00.000Z');
        $this->call('POST', '/api/admin/session', ['account' => 'arzu', 'password' => 'mauvais']);
        $this->call('POST', '/api/admin/session', ['account' => 'inconnu', 'password' => 'mauvais']);
        $this->signInAs('noe');

        $failed = array_values(array_filter($this->history('topic=connections'), static fn (mixed $row): bool => self::at($row, 'signIn.outcome') === 'FAILED'));
        // Au-delà de cinq, l'essai n'est même pas lu ; un prénom inventé ne laisse rien.
        self::assertSame([1, 5], array_map(static fn (mixed $row): mixed => self::at($row, 'signIn.attempts'), $failed));
        // On ne sait pas qui a essayé : ce n'est pas une action d'Arzu.
        self::assertSame([], $this->history('topic=connections&actor=arzu'));
    }

    public function testForgetsSignInsAfterNinetyDays(): void
    {
        $this->signInAs('arzu');
        $this->clock->now = new DateTimeImmutable('2026-11-08T00:00:00.001Z');
        $this->signInAs('noe');

        AdminSignIns::purge($this->pdo, $this->clock->now());

        self::assertSame(1, $this->rowCount('admin_sign_in'));
        self::assertSame(1, $this->rowCount('admin_sign_in', "account = 'noe'"));
    }

    public function testABrokenJournalNeverBlocksTheSignIn(): void
    {
        $this->pdo->exec('RENAME TABLE admin_sign_in TO admin_sign_in_absent');
        try {
            $this->signInAs('arzu');
        } finally {
            $this->pdo->exec('RENAME TABLE admin_sign_in_absent TO admin_sign_in');
        }
        self::assertSame(200, $this->call('GET', '/api/admin/session')->getStatusCode());
    }

    public function testNotesAMessageWrittenToADay(): void
    {
        $this->mailHost = 'smtp.test';
        $this->appointment('rdv', '2026-08-10 06:00:00', '2026-08-10 06:30:00', ['customerEmail' => 'lea@example.ch']);
        $this->signInAs('arzu');

        self::assertSame(200, $this->call('POST', '/api/admin/day', ['date' => '2026-08-10', 'action' => 'write', 'message' => 'Je serai en retard.', 'closeDay' => false, 'appointmentIds' => ['rdv']])->getStatusCode());

        $rows = Sql::rows($this->pdo, "SELECT actorId, entityId, changes FROM audit_event WHERE action = 'MESSAGE_SENT'");
        self::assertSame([['arzu', 'rdv']], array_map(static fn (array $row): array => [Row::string($row, 'actorId'), Row::string($row, 'entityId')], $rows));
        self::assertStringNotContainsString('retard', Row::string($rows[0] ?? [], 'changes'));
    }
}
