<?php

declare(strict_types=1);

namespace Arbeaute\Reservation;

use InvalidArgumentException;

/**
 * Port de `lib/reservation/customer-form.ts`, côté serveur : l'écran valide
 * pour guider, l'API revalide parce que l'écran n'est jamais une garantie.
 *
 * @phpstan-type CustomerValues array{firstName: string, lastName: string, email: string, phone: string, comment: string, consent: bool}
 */
final class CustomerForm
{
    /** @var list<string> */
    public const array FIELDS = ['firstName', 'lastName', 'email', 'phone', 'comment', 'consent'];

    /** @param CustomerValues $values */
    public static function validateField(string $field, array $values): ?string
    {
        return match ($field) {
            'firstName' => self::requiredText($values['firstName'], 'Indiquez votre prénom.', 'Le prénom doit contenir au maximum 100 caractères.'),
            'lastName' => self::requiredText($values['lastName'], 'Indiquez votre nom.', 'Le nom doit contenir au maximum 100 caractères.'),
            'email' => trim($values['email']) === '' ? 'Indiquez votre adresse e-mail.' : (self::accepts(static fn () => Identity::normalizeEmail($values['email'])) ? null : 'Saisissez une adresse e-mail valide.'),
            'phone' => trim($values['phone']) === '' ? 'Indiquez votre numéro de téléphone.' : (self::accepts(static fn () => Identity::normalizePhone($values['phone'])) ? null : 'Saisissez un numéro suisse ou international valide.'),
            'comment' => mb_strlen(trim($values['comment'])) > 1000 ? 'Le commentaire doit contenir au maximum 1000 caractères.' : null,
            'consent' => $values['consent'] ? null : 'Votre accord est nécessaire pour créer le rendez-vous.',
            default => null,
        };
    }

    /**
     * Ne valide que les champs demandés : le tunnel pose l'adresse seule, puis
     * le nom et le téléphone à qui n'est pas encore client.
     *
     * @param CustomerValues $values
     * @param list<string>   $fields
     * @return array<string, string>
     */
    public static function validateFields(array $values, array $fields): array
    {
        $errors = [];
        foreach ($fields as $field) {
            $error = self::validateField($field, $values);
            if ($error !== null) {
                $errors[$field] = $error;
            }
        }

        return $errors;
    }

    /**
     * @param CustomerValues $values
     * @return array<string, string>
     */
    public static function validate(array $values): array
    {
        return self::validateFields($values, self::FIELDS);
    }

    /**
     * @param CustomerValues $values
     * @return CustomerValues
     */
    public static function normalizeDisplay(array $values): array
    {
        return [
            'firstName' => trim($values['firstName']),
            'lastName' => trim($values['lastName']),
            'email' => Identity::normalizeEmail($values['email']),
            'phone' => Identity::formatPhoneForDisplay($values['phone']),
            'comment' => trim($values['comment']),
            'consent' => $values['consent'],
        ];
    }

    private static function requiredText(string $value, string $missing, string $tooLong): ?string
    {
        $length = mb_strlen(trim($value));

        return $length === 0 ? $missing : ($length > 100 ? $tooLong : null);
    }

    /** @param callable(): string $normalize */
    private static function accepts(callable $normalize): bool
    {
        try {
            $normalize();

            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }
}
