<?php

declare(strict_types=1);

namespace Arbeaute\Reservation;

use Arbeaute\Support\Contact;
use DateTimeImmutable;

/** Port de `lib/reservation/calendar.ts` : le fichier `.ics` d'un rendez-vous. */
final class Calendar
{
    /**
     * Le libellé passé est complet, groupe compris : un événement nommé
     * « Visage — Arbeauté » ne dirait pas lequel.
     */
    public static function appointment(string $id, string $serviceLabel, DateTimeImmutable $startsAt, DateTimeImmutable $endsAt, DateTimeImmutable $now): string
    {
        $description = implode("\n", [
            'Rendez-vous chez ' . Contact::NAME . '.',
            'Adresse : ' . Contact::ADDRESS,
            'Téléphone : ' . Contact::PHONE,
            'Mes rendez-vous : ' . Contact::WEBSITE . '/mes-rendez-vous',
        ]);

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Arbeauté//Rendez-vous//FR',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            "UID:{$id}@arbeaute-bulle.ch",
            'DTSTAMP:' . self::date($now),
            'DTSTART:' . self::date($startsAt),
            'DTEND:' . self::date($endsAt),
            'SUMMARY:' . self::escape($serviceLabel . ' — ' . Contact::NAME),
            'LOCATION:' . self::escape(Contact::ADDRESS),
            'DESCRIPTION:' . self::escape($description),
            'STATUS:CONFIRMED',
            'TRANSP:OPAQUE',
            'END:VEVENT',
            'END:VCALENDAR',
            '',
        ];

        return implode("\r\n", array_map(self::fold(...), $lines));
    }

    private static function date(DateTimeImmutable $instant): string
    {
        return $instant->setTimezone(LocalTime::utc())->format('Ymd\THis\Z');
    }

    private static function escape(string $value): string
    {
        return str_replace(['\\', "\n", ',', ';'], ['\\\\', '\\n', '\\,', '\\;'], $value);
    }

    /** RFC 5545 : 75 octets par ligne, accents compris, continuation par une espace. */
    private static function fold(string $line): string
    {
        $folded = [];
        $segment = '';
        foreach (mb_str_split($line) as $character) {
            $max = $folded === [] ? 75 : 74;
            if ($segment !== '' && strlen($segment) + strlen($character) > $max) {
                $folded[] = $folded === [] ? $segment : ' ' . $segment;
                $segment = $character;
            } else {
                $segment .= $character;
            }
        }
        $folded[] = $folded === [] ? $segment : ' ' . $segment;

        return implode("\r\n", $folded);
    }
}
