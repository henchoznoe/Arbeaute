<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Mail;

use Arbeaute\Mail\Templates;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/** Ce que chaque e-mail doit dire, et ce qu'aucun ne doit laisser croire. */
final class TemplatesTest extends TestCase
{
    private const string SITE = 'https://www.arbeaute-bulle.ch';
    private const string LINK = 'https://www.arbeaute-bulle.ch/mes-rendez-vous/connexion?jeton=abc';

    /**
     * @param array<string, mixed> $overrides
     * @return array{customerFirstName: ?string, customerLastName: string, serviceLabel: string, startsAt: DateTimeImmutable, endsAt: DateTimeImmutable, priceCents: int, hasRealdeals: bool, manageUrl: string, previousStartsAt?: ?DateTimeImmutable, package?: ?array{name: string, priceCents: int, sessionCount: int, installmentCount: int, isInitialAppointment: bool}}
     */
    private static function base(array $overrides = []): array
    {
        /** @phpstan-ignore return.type */
        return array_merge([
            'customerFirstName' => 'Marie',
            'customerLastName' => 'Dupont',
            'serviceLabel' => 'Soins visage — Soin visage bio',
            'manageUrl' => self::LINK,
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

    /** @param array{subject: string, text: string, html: string} $mail */
    private static function assertBothSay(string $expected, array $mail): void
    {
        self::assertStringContainsString($expected, self::plain($mail['text']));
        self::assertStringContainsString($expected, self::plain($mail['html']));
    }

    public function testConfirmationInTheSalonTimeZone(): void
    {
        $mail = Templates::confirmation(self::base(), self::SITE);
        self::assertSame('Rendez-vous confirmé : lundi 17 août à 13:30', $mail['subject']);
        foreach (['Bonjour Marie,', 'Votre rendez-vous est confirmé', 'Lundi 17 août 2026 à 13:30', 'Soins visage — Soin visage bio', '120 CHF, à payer sur place', 'Place du marché 25, 1630 Bulle', 'jusqu’à 24 heures avant, sans compter le week-end', 'due à 100 %', 'Répondez à cet e-mail'] as $expected) {
            self::assertBothSay($expected, $mail);
        }
        self::assertStringContainsString('Ajouter à mon agenda : https://calendar.google.com/calendar/render?action=TEMPLATE', $mail['text']);
        self::assertStringContainsString('dates=20260817T113000Z%2F20260817T123000Z', $mail['text']);
        self::assertStringContainsString('Déplacer ou annuler : ' . self::LINK, $mail['text']);
    }

    public function testRealdealsGreetingAndEscaping(): void
    {
        foreach ([Templates::confirmation(self::base(['hasRealdeals' => true]), self::SITE), Templates::rescheduled(self::base(['hasRealdeals' => true]), self::SITE)] as $mail) {
            self::assertBothSay('Bon Realdeals à présenter sur place', $mail);
            self::assertStringNotContainsString('120 CHF', self::plain($mail['text'] . $mail['html']));
        }
        self::assertStringContainsString('Bonjour Dupont,', Templates::confirmation(self::base(['customerFirstName' => ' ']), self::SITE)['text']);
        $hostile = Templates::confirmation(self::base(['customerFirstName' => '<script>alert(1)</script>']), self::SITE)['html'];
        self::assertStringNotContainsString('<script>', $hostile);
        self::assertStringContainsString('&lt;script&gt;', $hostile);
    }

    public function testPackageOpeningAndLaterSession(): void
    {
        $package = ['name' => 'Forfait Laser', 'priceCents' => 170_000, 'sessionCount' => 5, 'installmentCount' => 2, 'isInitialAppointment' => true];
        $opening = Templates::confirmation(self::base(['package' => $package]), self::SITE);
        self::assertSame('Forfait confirmé : lundi 17 août à 13:30', $opening['subject']);
        self::assertBothSay('Forfait Laser, 5 séances', $opening);
        self::assertBothSay("1'700 CHF, à payer sur place en 2 fois", $opening);
        $later = Templates::confirmation(self::base(['package' => ['isInitialAppointment' => false] + $package]), self::SITE);
        self::assertBothSay('Inclus dans : Forfait Laser', $later);
        self::assertStringNotContainsString('CHF', $later['text']);
        self::assertBothSay('Arzu doit encore décider', Templates::cancelled(self::base(['package' => $package]), self::SITE));
        self::assertStringNotContainsString('décider', Templates::cancelled(self::base(), self::SITE)['text']);
    }

    public function testRescheduledCancelledAndReminder(): void
    {
        $moved = Templates::rescheduled(self::base(['previousStartsAt' => new DateTimeImmutable('2026-08-16T08:00:00.000Z')]), self::SITE);
        self::assertSame('Rendez-vous déplacé : lundi 17 août à 13:30', $moved['subject']);
        self::assertStringContainsString('Avant : dimanche 16 août 2026 à 10:00', $moved['text']);
        self::assertStringNotContainsString('Avant :', Templates::rescheduled(self::base(), self::SITE)['text']);

        $cancelled = Templates::cancelled(self::base(), self::SITE);
        self::assertSame('Rendez-vous annulé : lundi 17 août à 13:30', $cancelled['subject']);
        self::assertBothSay('Lundi 17 août 2026 à 13:30', $cancelled);
        self::assertStringNotContainsString('Ajouter à mon agenda', $cancelled['text']);
        // Le lien vers la fiche Google porte des « & » : ils s'échappent dans le HTML.
        self::assertStringContainsString('query=Arbeaut%C3%A9%20Bulle&amp;query_place_id=', $cancelled['html']);
        self::assertStringContainsString('Prendre un autre rendez-vous : https://www.arbeaute-bulle.ch/reservation', $cancelled['text']);

        $open = Templates::reminder(self::base(), new DateTimeImmutable('2026-08-14T11:30:00.000Z'), self::SITE);
        self::assertSame('Rappel : rendez-vous lundi 17 août à 13:30', $open['subject']);
        self::assertBothSay('jusqu’au vendredi 14 août 2026 à 13:30', $open);
        self::assertStringNotContainsString('demain', $open['text']);
        $closed = Templates::reminder(self::base(), null, self::SITE);
        self::assertStringContainsString('Appeler Arzu : +41796756766', $closed['text']);
        self::assertStringContainsString('href="tel:+41796756766"', $closed['html']);
        self::assertStringNotContainsString('Déplacer ou annuler', $closed['text']);
    }

    public function testSeriesListsEachOccurrenceWithAPerSessionPrice(): void
    {
        $occurrences = [new DateTimeImmutable('2026-08-17T11:30:00.000Z'), new DateTimeImmutable('2026-08-24T11:30:00.000Z')];
        $mail = Templates::series(self::base(), $occurrences, self::SITE);
        self::assertSame('2 rendez-vous confirmés, dès le lundi 17 août', $mail['subject']);
        self::assertStringContainsString("Lundi 17 août 2026 à 13:30\nLundi 24 août 2026 à 13:30", $mail['text']);
        self::assertStringContainsString('Lundi 24 août 2026 à 13:30', $mail['html']);
        self::assertBothSay('120 CHF par séance', $mail);
    }

    public function testWeeklyDigestStaysShortAndCalmWhenEmpty(): void
    {
        $digest = ['periodLabel' => 'du 10 août 2026 au 16 août 2026', 'visitCount' => 12, 'workedLabel' => '9 h 30', 'revenueCents' => 145_000, 'noShowCount' => 0, 'topServiceLabel' => 'Visage — Soin éclat', 'upcomingCount' => 8];
        $mail = Templates::weeklyDigest($digest, self::SITE);
        self::assertSame('Votre semaine : 12 personnes reçues', $mail['subject']);
        foreach (['Votre semaine du 10 août au 16 août', 'Personnes reçues : 12', 'Temps de soin : 9 h 30', "Montant réalisé : 1'450 CHF", 'Soin le plus donné : Visage — Soin éclat', 'Semaine qui commence : 8 rendez-vous'] as $expected) {
            self::assertStringContainsString($expected, self::plain($mail['text']));
        }
        self::assertStringNotContainsString('Absences', $mail['text']);
        self::assertStringContainsString('Absences notées : 2', Templates::weeklyDigest(['noShowCount' => 2] + $digest, self::SITE)['text']);
        self::assertSame('Votre semaine : 1 personne reçue', Templates::weeklyDigest(['visitCount' => 1] + $digest, self::SITE)['subject']);
        $calm = Templates::weeklyDigest(['visitCount' => 0, 'upcomingCount' => 0] + $digest, self::SITE);
        self::assertSame('Votre semaine : aucune personne reçue', $calm['subject']);
        self::assertStringContainsString('Semaine qui commence : Aucun rendez-vous', $calm['text']);
        self::assertStringNotContainsString('Montant', $calm['text']);
    }

    public function testLateRequestMessagesNeverAnnounceAnAppointment(): void
    {
        $request = ['customerFirstName' => 'Léa', 'customerLastName' => 'Müller', 'customerPhone' => '079 123 45 67', 'serviceLabel' => 'Visage — Soin éclat', 'requestedStartsAt' => new DateTimeImmutable('2026-08-17T11:30:00.000Z'), 'answerBy' => new DateTimeImmutable('2026-08-17T11:00:00.000Z'), 'priceCents' => 9_000, 'hasRealdeals' => false, 'comment' => 'Si possible', 'manageUrl' => self::LINK];
        $toArzu = Templates::lateRequestSubmitted($request, self::SITE);
        // Le journal garde l'objet après l'effacement des coordonnées : pas de nom.
        self::assertSame('Nouvelle demande : lundi 17 août à 13:30', $toArzu['subject']);
        foreach (['Léa Müller aimerait venir', 'Lundi 17 août 2026 à 13:30', '079 123 45 67', '« Si possible »', 'Rien n’est réservé'] as $expected) {
            self::assertBothSay($expected, $toArzu);
        }
        self::assertStringContainsString('/admin/demandes', $toArzu['text']);
        self::assertStringContainsString('href="tel:0791234567"', $toArzu['html']);
        $received = Templates::lateRequestReceived($request, self::SITE);
        self::assertBothSay('Ce n’est pas encore un rendez-vous', $received);
        self::assertStringNotContainsString('confirmé', $received['text']);
        self::assertStringNotContainsString('fil-email.png', $received['html']);
        self::assertStringContainsString('Voir ma demande : ' . self::LINK, $received['text']);
        self::assertBothSay('Si elle n’a pas pu répondre à 13:00', $received);
        $expired = Templates::lateRequestExpired($request, self::SITE);
        self::assertSame('Demande sans réponse : lundi 17 août à 13:30', $expired['subject']);
        self::assertBothSay('vous n’avez pas de rendez-vous : merci de ne pas vous déplacer', $expired);
        $declined = Templates::lateRequestDeclined($request, 'Je suis en formation.', self::SITE);
        self::assertSame('Demande non acceptée : lundi 17 août à 13:30', $declined['subject']);
        self::assertBothSay('Visage — Soin éclat', $declined);
        self::assertBothSay('Son message : « Je suis en formation. »', $declined);
        $silent = Templates::lateRequestDeclined($request, null, self::SITE);
        self::assertStringNotContainsString('Son message', $silent['text']);
        self::assertStringContainsString('Choisir une autre heure : https://www.arbeaute-bulle.ch/reservation', $silent['text']);
    }

    public function testBookingOfTwoDatesListsEveryServiceAndOnePricePerDate(): void
    {
        $mail = Templates::booking([self::visit('2026-08-10', '90 CHF, à payer sur place'), ['services' => [self::service('2026-08-24T06:00:00.000Z', 'Visage — Soin éclat')], 'price' => '60 CHF, à payer sur place']], self::SITE);
        self::assertSame('2 rendez-vous confirmés, dès le lundi 10 août', $mail['subject']);
        foreach (['Lundi 10 août 2026 à 08:00', '08:00 Visage — Soin éclat', '08:30 Visage — Sourcils', '90 CHF, à payer sur place', 'Lundi 24 août 2026 à 08:00', '60 CHF, à payer sur place'] as $expected) {
            self::assertBothSay($expected, $mail);
        }
        self::assertStringNotContainsString('150 CHF', self::plain($mail['text'] . $mail['html']));
        self::assertStringNotContainsString('Ajouter à mon agenda', $mail['text'] . $mail['html']);
    }

    public function testBookingOfOneDateKeepsTheCalendarButton(): void
    {
        $mail = Templates::booking([self::visit('2026-08-10', '90 CHF, à payer sur place')], self::SITE);
        self::assertSame('Rendez-vous confirmé : lundi 10 août à 08:00', $mail['subject']);
        self::assertBothSay('08:30 Visage — Sourcils', $mail);
        self::assertStringContainsString('Ajouter à mon agenda', $mail['text']);
        self::assertStringContainsString('text=Visage+%E2%80%94+Soin+%C3%A9clat+%2B+Visage+%E2%80%94+Sourcils', $mail['text']);
        self::assertStringContainsString('dates=20260810T060000Z%2F20260810T070000Z', $mail['text']);
    }

    public function testCancellationSaysWhatIsKeptOnlyWhenSomethingIs(): void
    {
        [$first, $second] = self::visit('2026-08-10', null)['services'];
        $partial = Templates::visitCancelled([$first], [$second], self::SITE);
        self::assertSame('Soin annulé : lundi 10 août à 08:00', $partial['subject']);
        self::assertBothSay('Votre soin est annulé', $partial);
        self::assertBothSay('Vous gardez : Visage — Sourcils à 08:30.', $partial);
        self::assertStringNotContainsStringIgnoringCase('rendez-vous est annulé', $partial['text'] . $partial['html']);
        // Ce qui reste se lit avant ce qui part.
        foreach (['text', 'html'] as $part) {
            self::assertLessThan(strpos($partial[$part], 'Lundi 10 août 2026'), strpos($partial[$part], 'Vous gardez'), $part);
        }
        $two = Templates::visitCancelled([$first, $second], [self::service('2026-08-10T07:00:00.000Z', 'Visage — Cils')], self::SITE);
        self::assertSame('Soins annulés : lundi 10 août à 08:00', $two['subject']);
        self::assertBothSay('Vos soins sont annulés', $two);
        $whole = Templates::visitCancelled([$first, $second], [], self::SITE);
        self::assertBothSay('08:00 Visage — Soin éclat', $whole);
        self::assertBothSay('08:30 Visage — Sourcils', $whole);
        self::assertStringNotContainsString('Vous gardez', $whole['text'] . $whole['html']);
        self::assertSame('Rendez-vous annulé : lundi 10 août à 08:00', $whole['subject']);
        self::assertBothSay('Votre rendez-vous est annulé', $whole);
    }

    /** @return array{customerFirstName: ?string, customerLastName: string, serviceLabel: string, startsAt: DateTimeImmutable, endsAt: DateTimeImmutable, priceCents: int, hasRealdeals: bool, manageUrl: string} */
    private static function service(string $startsAt, string $label): array
    {
        $start = new DateTimeImmutable($startsAt);

        return ['customerFirstName' => 'Marie', 'customerLastName' => 'Dupont', 'serviceLabel' => $label, 'startsAt' => $start, 'endsAt' => $start->modify('+30 minutes'), 'priceCents' => 4_500, 'hasRealdeals' => false, 'manageUrl' => self::LINK];
    }

    /** @return array{services: non-empty-list<array{customerFirstName: ?string, customerLastName: string, serviceLabel: string, startsAt: DateTimeImmutable, endsAt: DateTimeImmutable, priceCents: int, hasRealdeals: bool, manageUrl: string}>, price: ?string} */
    private static function visit(string $date, ?string $price): array
    {
        return ['services' => [self::service("{$date}T06:00:00.000Z", 'Visage — Soin éclat'), self::service("{$date}T06:30:00.000Z", 'Visage — Sourcils')], 'price' => $price];
    }

    /** L'objet reste dans le journal des envois ; le code, lui, ne vit qu'un quart d'heure. */
    public function testTheLoginCodeIsReadableButNeverInTheSubject(): void
    {
        $mail = Templates::loginCode('Marie', '042137', 15, self::SITE);

        self::assertStringNotContainsString('042137', $mail['subject']);
        self::assertBothSay('042137', $mail);
        self::assertBothSay('Valable 15 minutes', $mail);
        self::assertStringNotContainsString("\n\n\n", $mail['text']);
    }

    public function testCarriesTheMessageOfTheOwner(): void
    {
        $service = self::service('2026-08-10T06:00:00.000Z', 'Visage — Soin éclat');
        $cancelled = Templates::visitCancelled([$service], [], self::SITE, "Je suis malade.\nÀ bientôt <3");
        self::assertBothSay('Votre rendez-vous est annulé', $cancelled);
        self::assertStringContainsString("« Je suis malade.\nÀ bientôt <3 »", $cancelled['text']);
        self::assertStringContainsString("Je suis malade.<br />\nÀ bientôt &lt;3", $cancelled['html']);

        $message = Templates::dayMessage(['services' => [$service], 'price' => null], 'Parking fermé.', self::SITE);
        self::assertBothSay('« Parking fermé. »', $message);
        self::assertStringNotContainsString('annulé', $message['text']);
        self::assertStringNotContainsString('Parking', $message['subject']);
    }

    public function testSaysAGiftIsFree(): void
    {
        $mail = Templates::confirmation([...self::service('2026-08-10T06:00:00.000Z', 'Visage — Soin éclat'), 'priceCents' => 0], self::SITE);
        self::assertBothSay('Offert', $mail);
        self::assertStringNotContainsString('CHF', $mail['text']);
    }
}
