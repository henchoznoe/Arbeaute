<?php

declare(strict_types=1);

namespace Arbeaute\Reservation;

use InvalidArgumentException;
use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumber;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;

/** Port de `lib/reservation/identity.ts`. */
final class Identity
{
    /**
     * L'expression de `z.email()` (Zod 4) : une adresse acceptée par l'ancien
     * site l'est par le nouveau, et inversement — l'unicité des clients en dépend.
     */
    private const string EMAIL_PATTERN = "/^(?!\\.)(?!.*\\.\\.)([A-Za-z0-9_'+\\-\\.]*)[A-Za-z0-9_+-]@([A-Za-z0-9][A-Za-z0-9\\-]*\\.)+[A-Za-z]{2,}$/";

    public static function normalizeEmail(string $value): string
    {
        $email = mb_strtolower(trim($value));
        if (preg_match(self::EMAIL_PATTERN, $email) !== 1) {
            throw new InvalidArgumentException('Invalid email');
        }

        return $email;
    }

    /** E.164, le numéro suisse étant la région par défaut. */
    public static function normalizePhone(string $value): string
    {
        $phone = self::parse($value) ?? throw new InvalidArgumentException('Invalid phone number');

        return PhoneNumberUtil::getInstance()->format($phone, PhoneNumberFormat::E164);
    }

    /** Présentation lisible, sans changer la normalisation enregistrée. */
    public static function formatPhoneForDisplay(string $value): string
    {
        $phone = self::parse($value);

        return $phone === null ? $value : PhoneNumberUtil::getInstance()->format($phone, PhoneNumberFormat::INTERNATIONAL);
    }

    /**
     * Ne dit pas lequel des deux champs a échoué : la réponse ne doit rien
     * apprendre à qui teste des adresses.
     *
     * @return array{email: string, phone: string}|null
     */
    public static function tryNormalize(string $email, string $phone): ?array
    {
        try {
            return ['email' => self::normalizeEmail($email), 'phone' => self::normalizePhone($phone)];
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    private static function parse(string $value): ?PhoneNumber
    {
        $util = PhoneNumberUtil::getInstance();
        try {
            $phone = $util->parse(trim($value), 'CH');
        } catch (NumberParseException) {
            return null;
        }

        return $util->isValidNumber($phone) ? $phone : null;
    }
}
