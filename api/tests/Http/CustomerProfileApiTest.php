<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Http;

use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Http\Messages;
use Psr\Http\Message\ResponseInterface;

/** « Mes coordonnées » : téléphone, rappels, adresse et téléchargement. */
final class CustomerProfileApiTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->bookableInstitute();
        $this->call('POST', '/api/bookings', self::bookingBody(['comment' => 'Peau sensible']));
        $this->signInCustomer();
        $this->notifier->sent = [];
    }

    public function testChangesThePhoneAndRemindersAndStaysSignedIn(): void
    {
        $this->appointment('passe', '2026-08-01 06:00:00', '2026-08-01 06:30:00', ['customerId' => $this->customerId(), 'customerPhone' => '+41791234567']);

        $response = $this->call('POST', '/api/me/profile', ['phone' => '079 765 43 21', 'remindersEnabled' => false]);

        self::assertSame(200, $response->getStatusCode());
        // Le numéro ferme les autres sessions ; celle-ci continue.
        $me = self::json($this->call('GET', '/api/me'));
        self::assertSame('+41 79 765 43 21', self::at($me, 'customer.phone'));
        self::assertFalse(self::at($me, 'customer.remindersEnabled'));
        self::assertSame(1, $this->rowCount('appointment', "customerPhone = '+41797654321' AND status = 'CONFIRMED' AND id <> 'passe'"));
        self::assertSame(1, $this->rowCount('appointment', "customerPhone = '+41791234567' AND id = 'passe'"));
        // L'historique dit ce qui a changé, jamais la valeur.
        $changes = Row::string(Sql::rows($this->pdo, "SELECT changes FROM audit_event WHERE entityType = 'CUSTOMER' AND action = 'UPDATED'")[0] ?? [], 'changes');
        self::assertStringContainsString('phoneChanged', $changes);
        self::assertStringNotContainsString('797654321', $changes);
    }

    public function testRefusesAnInvalidPhoneOrAVisitor(): void
    {
        self::assertSame(422, $this->call('POST', '/api/me/profile', ['phone' => '12', 'remindersEnabled' => true])->getStatusCode());
        self::assertSame(403, $this->call('POST', '/api/me/profile', ['phone' => '079 765 43 21', 'remindersEnabled' => true], sameOrigin: false)->getStatusCode());
        $this->cookies = [];
        self::assertSame(401, $this->call('POST', '/api/me/profile', ['phone' => '079 765 43 21', 'remindersEnabled' => true])->getStatusCode());
        self::assertSame(401, $this->call('POST', '/api/me/email', ['email' => 'neuve@example.ch'])->getStatusCode());
        self::assertSame(303, $this->call('GET', '/api/me/data')->getStatusCode());
    }

    /** La session marche encore : dire qu'elle a expiré ferait redemander un code pour rien. */
    public function testTooManyChangesDoNotPretendTheSessionExpired(): void
    {
        $save = fn (): ResponseInterface => $this->call('POST', '/api/me/profile', ['phone' => '079 123 45 67', 'remindersEnabled' => true]);
        for ($change = 0; $change < 10; $change++) {
            self::assertSame(200, $save()->getStatusCode());
        }

        $refused = $save();
        self::assertSame(429, $refused->getStatusCode());
        self::assertSame(Messages::CHANGES_TOO_MANY, self::at(self::json($refused), 'message'));
        self::assertSame(429, $this->call('POST', '/api/me/appointments/inconnu/cancel')->getStatusCode());
        self::assertSame(200, $this->call('GET', '/api/me')->getStatusCode());
    }

    public function testChangesTheAddressOnlyWithTheCodeSentToIt(): void
    {
        self::assertSame(200, $this->call('POST', '/api/me/email', ['email' => 'Neuve@example.ch'])->getStatusCode());
        self::assertSame(['new-email-code:neuve@example.ch'], $this->notifier->sent);
        self::assertSame('lea@example.ch', self::at(self::json($this->call('GET', '/api/me')), 'customer.email'));
        $code = $this->notifier->loginCode;

        // Ni pour une autre adresse, ni pour ouvrir l'espace.
        self::assertSame(409, $this->call('POST', '/api/me/email/confirm', ['email' => 'autre@example.ch', 'code' => $code])->getStatusCode());
        self::assertSame(401, $this->call('POST', '/api/session', ['email' => 'lea@example.ch', 'code' => $code])->getStatusCode());
        self::assertSame(409, $this->call('POST', '/api/me/email/confirm', ['email' => 'neuve@example.ch', 'code' => $code === '000000' ? '111111' : '000000'])->getStatusCode());

        self::assertSame(200, $this->call('POST', '/api/me/email/confirm', ['email' => 'neuve@example.ch', 'code' => $code])->getStatusCode());
        self::assertSame('neuve@example.ch', self::at(self::json($this->call('GET', '/api/me')), 'customer.email'));
        self::assertSame(1, $this->rowCount('appointment', "customerEmail = 'neuve@example.ch'"));
        // L'ancienne adresse est prévenue.
        self::assertContains('email-changed:lea@example.ch', $this->notifier->sent);
    }

    public function testRefusesAnAddressAlreadyUsed(): void
    {
        $this->customer('autre', 'zoe@example.ch');

        self::assertSame(409, $this->call('POST', '/api/me/email', ['email' => 'zoe@example.ch'])->getStatusCode());
        self::assertSame(422, $this->call('POST', '/api/me/email', ['email' => 'lea@example.ch'])->getStatusCode());
        self::assertSame([], $this->notifier->sent);
    }

    /** Prise par quelqu'un d'autre entre l'envoi du code et sa saisie. */
    public function testRefusesAnAddressTakenMeanwhile(): void
    {
        $this->call('POST', '/api/me/email', ['email' => 'neuve@example.ch']);
        $this->customer('autre', 'neuve@example.ch');

        self::assertSame(409, $this->call('POST', '/api/me/email/confirm', ['email' => 'neuve@example.ch', 'code' => $this->notifier->loginCode])->getStatusCode());
        self::assertNotContains('email-changed:lea@example.ch', $this->notifier->sent);
    }

    public function testDownloadsOwnDataWithoutTheNotesOrSomeoneElse(): void
    {
        $this->pdo->exec("UPDATE customer SET internalNote = 'NOTE-SECRETE', allergies = 'ALLERGIE-SECRETE'");
        $this->customer('autre', 'zoe@example.ch');
        $this->appointment('autrui', '2026-08-03 06:00:00', '2026-08-03 06:30:00', ['customerId' => 'autre', 'comment' => 'PAS-A-MOI']);

        $response = $this->call('GET', '/api/me/data');

        self::assertSame('attachment; filename="arbeaute-mes-donnees-2026-08-09.txt"', $response->getHeaderLine('Content-Disposition'));
        $text = (string) $response->getBody();
        foreach (['E-mail : lea@example.ch', 'Visage — Soin éclat', 'Peau sensible', 'MES FORFAITS', 'info@arbeaute.ch'] as $expected) {
            self::assertStringContainsString($expected, $text);
        }
        foreach (['SECRETE', 'PAS-A-MOI'] as $hidden) {
            self::assertStringNotContainsString($hidden, $text);
        }
    }

    private function customerId(): string
    {
        return Row::string(Sql::rows($this->pdo, 'SELECT id FROM customer')[0] ?? [], 'id');
    }
}
