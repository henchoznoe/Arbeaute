<?php

declare(strict_types=1);

namespace Arbeaute\Reservation;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Port de `lib/reservation/time.ts`.
 *
 * Tout est ancré sur Europe/Zurich, jamais sur le fuseau du serveur ni du
 * visiteur. Les jours circulent en « clés de date » `YYYY-MM-DD` ; les instants
 * sont des DateTimeImmutable en UTC.
 */
final class LocalTime
{
    public const string TIME_ZONE = 'Europe/Zurich';

    /** Règle publique : un rendez-vous reste modifiable jusqu'à 24 h avant, sans compter le week-end. */
    public const int CUSTOMER_CHANGE_CUTOFF_HOURS = 24;

    public static function zone(): DateTimeZone
    {
        return new DateTimeZone(self::TIME_ZONE);
    }

    public static function utc(): DateTimeZone
    {
        return new DateTimeZone('UTC');
    }

    public static function isDateKey(string $value): bool
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) !== 1) {
            return false;
        }

        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }

    public static function addLocalDays(string $dateKey, int $amount): string
    {
        return self::dateKeyToUtcMidnight($dateKey)->modify(sprintf('%+d days', $amount))->format('Y-m-d');
    }

    /** @return list<string> liste inclusive, dans l'ordre chronologique */
    public static function dateKeysInRange(string $startDateKey, string $endDateKey): array
    {
        if (!self::isDateKey($startDateKey) || !self::isDateKey($endDateKey)) {
            throw new InvalidArgumentException('Invalid date');
        }
        if ($endDateKey < $startDateKey) {
            throw new InvalidArgumentException('Invalid date range');
        }

        $dateKeys = [];
        for ($cursor = $startDateKey; $cursor <= $endDateKey; $cursor = self::addLocalDays($cursor, 1)) {
            $dateKeys[] = $cursor;
        }

        return $dateKeys;
    }

    public static function localDateMinuteToUtc(string $dateKey, int $minute): DateTimeImmutable
    {
        if (!self::isDateKey($dateKey) || $minute < 0 || $minute > 24 * 60) {
            throw new InvalidArgumentException('Invalid local date-time');
        }
        if ($minute === 24 * 60) {
            return self::localDateMinuteToUtc(self::addLocalDays($dateKey, 1), 0);
        }

        $local = new DateTimeImmutable(sprintf('%s %02d:%02d:00', $dateKey, intdiv($minute, 60), $minute % 60), self::zone());

        return $local->setTimezone(self::utc());
    }

    /** @return array{start: DateTimeImmutable, end: DateTimeImmutable} */
    public static function localDayBounds(string $dateKey): array
    {
        return [
            'start' => self::localDateMinuteToUtc($dateKey, 0),
            'end' => self::localDateMinuteToUtc(self::addLocalDays($dateKey, 1), 0),
        ];
    }

    /** 0 = dimanche … 6 = samedi, comme `Date#getUTCDay`. */
    public static function localDayOfWeek(string $dateKey): int
    {
        return (int) self::dateKeyToUtcMidnight($dateKey)->format('w');
    }

    public static function localDateKey(DateTimeInterface $instant): string
    {
        return DateTimeImmutable::createFromInterface($instant)->setTimezone(self::zone())->format('Y-m-d');
    }

    public static function localWeekStart(string $anchorDateKey): string
    {
        $dayOfWeek = self::localDayOfWeek($anchorDateKey);

        return self::addLocalDays($anchorDateKey, $dayOfWeek === 0 ? -6 : 1 - $dayOfWeek);
    }

    /** @return list<string> */
    public static function localWeekDateKeys(string $anchorDateKey): array
    {
        $monday = self::localWeekStart($anchorDateKey);

        return array_map(static fn (int $index): string => self::addLocalDays($monday, $index), range(0, 6));
    }

    /**
     * Bornes de réservation. L'horizon s'ajoute en mois calendaires et se cale
     * sur le dernier jour d'un mois plus court (31 janvier + 1 mois = 28 février),
     * comme `addMonths` de date-fns.
     *
     * @return array{min: string, max: string, latest: DateTimeImmutable}
     */
    public static function bookingDateLimits(DateTimeImmutable $now, int $bookingHorizonMonths): array
    {
        $latest = self::addMonths($now->setTimezone(self::utc()), $bookingHorizonMonths);

        return ['min' => self::localDateKey($now), 'max' => self::localDateKey($latest), 'latest' => $latest];
    }

    /**
     * La veille ouvrable à la même heure : lundi 9 h → vendredi 9 h. Un
     * rendez-vous du week-end se compte depuis samedi 0 h. L'heure d'été ne
     * change qu'un dimanche : reculer en jours suisses garde donc 24 heures.
     */
    public static function customerChangeDeadline(DateTimeImmutable $startsAt): DateTimeImmutable
    {
        $local = $startsAt->setTimezone(self::zone());
        $deadline = match ($local->format('N')) {
            '1' => $local->modify('-3 days'),
            '6' => $local->modify('midnight -1 day'),
            '7' => $local->modify('midnight -2 days'),
            default => $local->modify('-1 day'),
        };

        return $deadline->setTimezone(self::utc());
    }

    /** Avance de `$amount` jours, samedis et dimanches non comptés : jeudi + 2 → lundi. */
    public static function addWorkingDays(string $dateKey, int $amount): string
    {
        while ($amount > 0) {
            $dateKey = self::addLocalDays($dateKey, 1);
            if (!in_array(self::localDayOfWeek($dateKey), [0, 6], true)) {
                $amount--;
            }
        }

        return $dateKey;
    }

    public static function formatSlotTime(DateTimeInterface $instant): string
    {
        return DateTimeImmutable::createFromInterface($instant)->setTimezone(self::zone())->format('H:i');
    }

    /** Même écriture que `Date#toISOString` : `2026-08-10T06:00:00.000Z`. */
    public static function toIso(DateTimeInterface $instant): string
    {
        return DateTimeImmutable::createFromInterface($instant)->setTimezone(self::utc())->format('Y-m-d\TH:i:s.v\Z');
    }

    /** Millisecondes depuis l'époque Unix, l'unité de calcul du moteur de créneaux. */
    public static function toMilliseconds(DateTimeInterface $instant): int
    {
        return intdiv((int) $instant->format('Uu'), 1000);
    }

    public static function fromMilliseconds(int $milliseconds): DateTimeImmutable
    {
        $seconds = intdiv($milliseconds, 1000);
        $remainder = $milliseconds - $seconds * 1000;
        if ($remainder < 0) {
            $seconds--;
            $remainder += 1000;
        }
        $instant = DateTimeImmutable::createFromFormat('U.u', sprintf('%d.%06d', $seconds, $remainder * 1000), self::utc());

        return $instant !== false ? $instant : throw new InvalidArgumentException('Invalid instant');
    }

    /** Lecture d'une colonne DATETIME(3), stockée en UTC. */
    public static function fromDatabase(string $value): DateTimeImmutable
    {
        $instant = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s.u', str_contains($value, '.') ? $value : $value . '.000', self::utc());

        return $instant !== false ? $instant : throw new InvalidArgumentException("Invalid database instant: {$value}");
    }

    public static function toDatabase(DateTimeInterface $instant): string
    {
        return DateTimeImmutable::createFromInterface($instant)->setTimezone(self::utc())->format('Y-m-d H:i:s.v');
    }

    private static function dateKeyToUtcMidnight(string $dateKey): DateTimeImmutable
    {
        if (!self::isDateKey($dateKey)) {
            throw new InvalidArgumentException('Invalid date');
        }
        $midnight = DateTimeImmutable::createFromFormat('!Y-m-d', $dateKey, self::utc());

        return $midnight !== false ? $midnight : throw new InvalidArgumentException('Invalid date');
    }

    /** Ajout de mois calendaires calé sur la fin d'un mois plus court, comme `addMonths` de date-fns. */
    public static function addMonths(DateTimeImmutable $instant, int $months): DateTimeImmutable
    {
        $year = (int) $instant->format('Y');
        $month = (int) $instant->format('n') + $months;
        $year += intdiv($month - 1, 12);
        $month = ($month - 1) % 12 + 1;
        $day = min((int) $instant->format('j'), (int) $instant->setDate($year, $month, 1)->format('t'));

        return $instant->setDate($year, $month, $day);
    }
}
