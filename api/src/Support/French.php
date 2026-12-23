<?php

declare(strict_types=1);

namespace Arbeaute\Support;

use Arbeaute\Reservation\LocalTime;
use DateTimeImmutable;

/**
 * Mises en forme françaises, écrites à la main plutôt que confiées à `intl` :
 * l'extension n'est pas garantie sur l'hébergement, et la version Next.js
 * avait déjà dû corriger ICU (virgules, séparateurs) pour obtenir ces formes.
 */
final class French
{
    private const array WEEKDAYS = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
    private const array MONTHS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    /** « 30 CHF », « 1'250 CHF », « 75.50 CHF », avec une espace insécable. */
    public static function price(int $priceCents): string
    {
        $absolute = abs($priceCents);
        $francs = number_format(intdiv($absolute, 100), 0, '', "'");
        $centimes = $absolute % 100;

        return ($priceCents < 0 ? '-' : '') . $francs . ($centimes !== 0 ? sprintf('.%02d', $centimes) : '') . "\u{00A0}CHF";
    }

    /** « 17 août 2026 ». */
    public static function dayDate(DateTimeImmutable $instant): string
    {
        return self::dayMonth($instant) . ' ' . $instant->setTimezone(LocalTime::zone())->format('Y');
    }

    /** « lundi 17 août ». */
    public static function weekdayDate(DateTimeImmutable $instant): string
    {
        return self::WEEKDAYS[(int) $instant->setTimezone(LocalTime::zone())->format('w')] . ' ' . self::dayMonth($instant);
    }

    /** « lundi 17 août 2026 ». */
    public static function longDate(DateTimeImmutable $instant): string
    {
        return self::weekdayDate($instant) . ' ' . $instant->setTimezone(LocalTime::zone())->format('Y');
    }

    /** « lundi 17 août 2026 à 14:00 ». */
    public static function appointmentDate(DateTimeImmutable $instant): string
    {
        return self::longDate($instant) . ' à ' . LocalTime::formatSlotTime($instant);
    }

    /**
     * Le libellé complet d'un soin, groupe compris : « Visage » existe dans
     * plusieurs groupes.
     */
    public static function serviceLabel(string $serviceName, ?string $categoryName): string
    {
        return $categoryName !== null && $categoryName !== '' ? "{$categoryName} — {$serviceName}" : $serviceName;
    }

    private static function dayMonth(DateTimeImmutable $instant): string
    {
        $local = $instant->setTimezone(LocalTime::zone());

        return (int) $local->format('j') . ' ' . self::MONTHS[(int) $local->format('n') - 1];
    }
}
