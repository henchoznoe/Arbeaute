<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Mail;

use Arbeaute\Mail\Templates;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/** Les cas de `tests/email/templates.test.ts` (version Next.js), repris un à un. */
final class TemplatesTest extends TestCase
{
    private const string SITE = 'https://www.arbeaute-bulle.ch';

    /**
     * @param array<string, mixed> $overrides
     * @return array{customerFirstName: ?string, customerLastName: string, serviceLabel: string, startsAt: DateTimeImmutable, endsAt: DateTimeImmutable, priceCents: int, hasRealdeals: bool, customerEmail: ?string, previousStartsAt?: ?DateTimeImmutable, package?: ?array{name: string, priceCents: int, sessionCount: int, installmentCount: int, isInitialAppointment: bool}}
     */
    private static function base(array $overrides = []): array
    {
        /** @phpstan-ignore return.type */
        return array_merge([
            'customerFirstName' => 'Marie',
            'customerLastName' => 'Dupont',
            'serviceLabel' => 'Soins visage — Soin visage bio',
            'customerEmail' => 'marie@example.com',
            'startsAt' => new DateTimeImmutable('2026-08-17T11:30:00.000Z'),
            'endsAt' => new DateTimeImmutable('2026-08-17T12:30:00.000Z'),
            'priceCents' => 12_000,
            'hasRealdeals' => false,
        ], $overrides);
    }

    private static function plain(string $value): string
    {
        return str_replace("\u{00A0}", ' ', $value);
    }

    public function testConfirmationInTheSalonTimeZoneWithAFullSummary(): void
    {
        $mail = Templates::confirmation(self::base(), self::SITE);
        self::assertSame('Rendez-vous confirmé — lundi 17 août 2026 à 13:30', $mail['subject']);
        foreach (['Soin : Soins visage — Soin visage bio', 'Date : lundi 17 août 2026', 'Heure : 13:30', 'Prix : 120 CHF', 'Place du marché 25, 1630 Bulle', 'Bonjour Marie,', 'votre adresse e-mail suffit', 'il arrive sur info@arbeaute.ch'] as $expected) {
            self::assertStringContainsString($expected, self::plain($mail['text']));
        }
        self::assertStringNotContainsString('téléphone', $mail['text']);
        self::assertStringContainsString('<!doctype html>', $mail['html']);
        self::assertStringContainsString('Votre rendez-vous est confirmé', $mail['html']);
        self::assertStringContainsString('Ajouter à mon agenda : https://calendar.google.com/calendar/render?action=TEMPLATE', $mail['text']);
        self::assertStringContainsString('dates=20260817T113000Z%2F20260817T123000Z', $mail['text']);
        self::assertStringContainsString('Déplacer ou annuler : https://www.arbeaute-bulle.ch/mes-rendez-vous/connexion?email=marie%40example.com', $mail['text']);
    }

    public function testRealdealsGreetingEscapingAndManageLink(): void
    {
        foreach ([Templates::confirmation(self::base(['hasRealdeals' => true]), self::SITE), Templates::rescheduled(self::base(['hasRealdeals' => true]), self::SITE)] as $mail) {
            foreach ([$mail['text'], $mail['html']] as $body) {
                self::assertStringContainsString('Bon Realdeals à présenter sur place', $body);
                self::assertStringNotContainsString('120', self::plain($body));
            }
        }
        self::assertStringContainsString('Bonjour Dupont,', Templates::confirmation(self::base(['customerFirstName' => ' ']), self::SITE)['text']);
        $hostile = Templates::confirmation(self::base(['customerFirstName' => '<script>alert(1)</script>']), self::SITE)['html'];
        self::assertStringNotContainsString('<script>', $hostile);
        self::assertStringContainsString('&lt;script&gt;', $hostile);
        $withoutEmail = Templates::confirmation(self::base(['customerEmail' => null]), self::SITE)['text'];
        self::assertStringContainsString('Déplacer ou annuler : https://www.arbeaute-bulle.ch/mes-rendez-vous', $withoutEmail);
        self::assertStringNotContainsString('connexion?email=', $withoutEmail);
        self::assertStringContainsString('email=marie%2Binstitut%40example.com', Templates::confirmation(self::base(['customerEmail' => 'marie+institut@example.com']), self::SITE)['text']);
    }

    public function testPackageOpeningAndLaterSession(): void
    {
        $package = ['name' => 'Forfait Laser', 'priceCents' => 170_000, 'sessionCount' => 5, 'installmentCount' => 2, 'isInitialAppointment' => true];
        $opening = Templates::confirmation(self::base(['package' => $package]), self::SITE);
        self::assertSame('Forfait confirmé — lundi 17 août 2026 à 13:30', $opening['subject']);
        foreach (['Forfait : Forfait Laser', 'Premier soin : Soins visage — Soin visage bio', 'Séances : 5', "Prix total du forfait : 1'700 CHF", 'Modalité de paiement sur place : en 2 fois'] as $expected) {
            self::assertStringContainsString($expected, self::plain($opening['text']));
        }
        $later = Templates::confirmation(self::base(['package' => ['isInitialAppointment' => false] + $package]), self::SITE);
        self::assertStringContainsString('Prix : inclus dans le forfait', $later['text']);
        self::assertStringContainsString('Modalité de paiement du forfait : en 2 fois sur place', $later['text']);
        self::assertStringContainsString('compté', Templates::cancelled(self::base(['package' => $package]), self::SITE)['text']);
    }

    public function testRescheduledCancelledAndReminder(): void
    {
        $moved = Templates::rescheduled(self::base(['previousStartsAt' => new DateTimeImmutable('2026-08-16T08:00:00.000Z')]), self::SITE);
        self::assertStringContainsString('Ancien horaire : dimanche 16 août 2026 à 10:00.', $moved['text']);
        self::assertStringNotContainsString('Ancien horaire', Templates::rescheduled(self::base(), self::SITE)['text']);

        $cancelled = Templates::cancelled(self::base(), self::SITE);
        self::assertSame('Rendez-vous annulé — lundi 17 août 2026 à 13:30', $cancelled['subject']);
        self::assertStringContainsString('Était prévu le : lundi 17 août 2026 à 13:30', $cancelled['text']);
        self::assertStringNotContainsString('Ajouter à mon agenda', $cancelled['text']);
        self::assertStringContainsString('Prendre un rendez-vous : https://www.arbeaute-bulle.ch/reservation', $cancelled['text']);

        $open = Templates::reminder(self::base(), new DateTimeImmutable('2026-08-16T11:30:00.000Z'), self::SITE);
        self::assertSame('Rappel — votre rendez-vous lundi 17 août 2026 à 13:30', $open['subject']);
        self::assertStringContainsString('jusqu’au dimanche 16 août 2026 à 13:30', $open['text']);
        self::assertStringNotContainsString('demain', $open['text']);
        $closed = Templates::reminder(self::base(), null, self::SITE);
        self::assertStringContainsString('appelez-nous dès que possible au +41 79 675 67 66', $closed['text']);
        self::assertStringNotContainsString('Déplacer ou annuler', $closed['text']);
    }

    public function testSeriesListsEachOccurrenceWithAPerSessionPrice(): void
    {
        $occurrences = [new DateTimeImmutable('2026-08-17T11:30:00.000Z'), new DateTimeImmutable('2026-08-24T11:30:00.000Z')];
        $mail = Templates::series(self::base(), $occurrences, self::SITE);
        self::assertSame('2 rendez-vous confirmés — à partir du lundi 17 août 2026', $mail['subject']);
        self::assertStringContainsString("lundi 17 août 2026 à 13:30\nlundi 24 août 2026 à 13:30", $mail['text']);
        self::assertStringContainsString('Prix par séance : 120 CHF', self::plain($mail['text']));
        self::assertSame(2, substr_count($mail['html'], '<li>'));
    }

    public function testWeeklyDigestAnswersFourQuestionsAndStaysCalmWhenEmpty(): void
    {
        $digest = ['periodLabel' => 'du 10 août 2026 au 16 août 2026', 'visitCount' => 12, 'workedLabel' => '9 h 30', 'revenueCents' => 145_000, 'noShowCount' => 0, 'topServiceLabel' => 'Visage — Soin éclat', 'upcomingCount' => 8];
        $mail = Templates::weeklyDigest($digest, self::SITE);
        self::assertSame('12 personnes reçues du 10 août 2026 au 16 août 2026', $mail['subject']);
        foreach (['Personnes reçues : 12', 'Temps de soin : 9 h 30', "Montant réalisé : 1'450 CHF", 'Soin le plus donné : Visage — Soin éclat', 'Semaine qui commence : 8 rendez-vous'] as $expected) {
            self::assertStringContainsString($expected, self::plain($mail['text']));
        }
        self::assertStringNotContainsString('Absences', $mail['text']);
        self::assertStringContainsString('Absences notées : 2', Templates::weeklyDigest(['noShowCount' => 2] + $digest, self::SITE)['text']);
        $calm = Templates::weeklyDigest(['visitCount' => 0, 'upcomingCount' => 0] + $digest, self::SITE);
        self::assertSame('Semaine calme du 10 août 2026 au 16 août 2026', $calm['subject']);
        self::assertStringContainsString('Aucun rendez-vous n’est encore pris', $calm['text']);
    }

    public function testLateRequestMessagesNeverAnnounceAnAppointment(): void
    {
        $request = ['customerFirstName' => 'Léa', 'customerLastName' => 'Müller', 'customerPhone' => '079 123 45 67', 'serviceLabel' => 'Visage — Soin éclat', 'requestedStartsAt' => new DateTimeImmutable('2026-08-17T11:30:00.000Z'), 'priceCents' => 9_000, 'hasRealdeals' => false, 'comment' => 'Si possible', 'customerEmail' => 'lea@example.ch'];
        $toArzu = Templates::lateRequestSubmitted($request, self::SITE);
        self::assertSame('Demande pour lundi 17 août 2026 à 13:30', $toArzu['subject']);
        foreach (['Léa Müller aimerait venir lundi 17 août 2026 à 13:30.', 'Téléphone : 079 123 45 67', 'Message : Si possible', 'Rien n’est réservé', '/admin/demandes'] as $expected) {
            self::assertStringContainsString($expected, $toArzu['text']);
        }
        $received = Templates::lateRequestReceived($request, self::SITE);
        self::assertStringContainsString('Ce n’est pas encore un rendez-vous', $received['text']);
        self::assertStringNotContainsString('confirmé', $received['text']);
        self::assertStringContainsString('Voir ma demande : https://www.arbeaute-bulle.ch/mes-rendez-vous/connexion?email=lea%40example.ch', $received['text']);
        $declined = Templates::lateRequestDeclined($request, 'Je suis en formation.', self::SITE);
        self::assertSame('Demande non retenue — lundi 17 août 2026', $declined['subject']);
        self::assertStringContainsString('Votre demande portait sur Visage — Soin éclat.', $declined['text']);
        self::assertStringContainsString("\n\nJe suis en formation.", $declined['text']);
        self::assertStringContainsString('Voir les heures libres : https://www.arbeaute-bulle.ch/reservation', Templates::lateRequestDeclined($request, null, self::SITE)['text']);
    }
}
