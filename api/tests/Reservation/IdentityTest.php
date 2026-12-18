<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Reservation;

use Arbeaute\Reservation\CustomerForm;
use Arbeaute\Reservation\Customers;
use Arbeaute\Reservation\Identity;
use Arbeaute\Reservation\Realdeals;
use PHPUnit\Framework\TestCase;

/** Ports de `identity.test.ts`, `customer-form.test.ts` et de la clé de recherche de `customers.test.ts`. */
final class IdentityTest extends TestCase
{
    public function testNormalizesEmailCasingAndWhitespace(): void
    {
        self::assertSame('client@example.ch', Identity::normalizeEmail('  CLIENT@Example.CH '));
    }

    public function testNormalizesSwissAndInternationalPhoneNumbersToE164(): void
    {
        self::assertSame('+41791234567', Identity::normalizePhone('079 123 45 67'));
        self::assertSame('+33612345678', Identity::normalizePhone('+33 6 12 34 56 78'));
    }

    public function testFormatsValidPhoneNumbersForReview(): void
    {
        self::assertSame('+41 79 123 45 67', Identity::formatPhoneForDisplay('079 123 45 67'));
        self::assertSame('+33 6 12 34 56 78', Identity::formatPhoneForDisplay('+33 6 12 34 56 78'));
        self::assertSame('123', Identity::formatPhoneForDisplay('123'));
    }

    public function testRejectsAnInvalidPairWithoutRevealingWhichFieldFailed(): void
    {
        self::assertNull(Identity::tryNormalize('client@example.ch', '123'));
        self::assertNull(Identity::tryNormalize('invalid', '079 123 45 67'));
    }

    public function testAcceptsTheSameAddressesAsZod(): void
    {
        foreach (["o'brien+rdv@mail.example.ch", 'a_b-c@sub.domaine.ch'] as $valid) {
            self::assertSame($valid, Identity::normalizeEmail($valid));
        }
        foreach (['.lea@example.ch', 'lea..m@example.ch', 'lea.@example.ch', 'lea@example', 'léa@example.ch'] as $invalid) {
            self::assertNull(Identity::tryNormalize($invalid, '079 123 45 67'), $invalid);
        }
    }

    public function testNormalizesTheSearchableNameWithoutAccents(): void
    {
        self::assertSame('lea muller', Customers::searchName('  Léa ', 'Müller  '));
        self::assertSame('ozgur', Customers::searchName(null, 'Özgür'));
    }

    /** @return array{firstName: string, lastName: string, email: string, phone: string, comment: string, consent: bool} */
    private static function validValues(): array
    {
        return ['firstName' => ' Arzu ', 'lastName' => 'Yurdakul ', 'email' => ' ARZU@example.ch', 'phone' => '079 123 45 67', 'comment' => ' À bientôt ', 'consent' => true];
    }

    public function testAcceptsTheUsualSpacesOfASwissNumber(): void
    {
        self::assertSame([], CustomerForm::validate(self::validValues()));
    }

    public function testAttachesEachErrorToItsField(): void
    {
        $errors = CustomerForm::validate(['firstName' => '', 'email' => 'invalide', 'phone' => '123', 'consent' => false] + self::validValues());

        self::assertSame([
            'firstName' => 'Indiquez votre prénom.',
            'email' => 'Saisissez une adresse e-mail valide.',
            'phone' => 'Saisissez un numéro suisse ou international valide.',
            'consent' => 'Votre accord est nécessaire pour créer le rendez-vous.',
        ], $errors);
    }

    public function testValidatesOnlyTheRequestedFields(): void
    {
        self::assertSame([], CustomerForm::validateFields(['firstName' => '', 'lastName' => ''] + self::validValues(), ['email']));
    }

    public function testPreparesANormalizedPresentation(): void
    {
        self::assertSame(
            ['firstName' => 'Arzu', 'lastName' => 'Yurdakul', 'email' => 'arzu@example.ch', 'phone' => '+41 79 123 45 67', 'comment' => 'À bientôt', 'consent' => true],
            CustomerForm::normalizeDisplay(self::validValues()),
        );
    }

    public function testAcceptsAVoucherUntilItsLastDayInclusive(): void
    {
        self::assertTrue(Realdeals::acceptsOn('2026-08-10', '2026-08-10'));
        self::assertFalse(Realdeals::acceptsOn('2026-08-09', '2026-08-10'));
        self::assertFalse(Realdeals::acceptsOn(null, '2026-08-10'));
    }
}
