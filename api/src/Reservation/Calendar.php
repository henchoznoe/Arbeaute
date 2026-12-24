<?php

declare(strict_types=1);

namespace Arbeaute\Reservation;

use Arbeaute\Support\Contact;
use Arbeaute\Support\French;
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
        return self::file(self::event($id, $serviceLabel, $startsAt, $endsAt, $now));
    }

    /**
     * Un événement par visite. L'UID est celui de la visite : un déplacement
     * met à jour le même événement.
     *
     * @param non-empty-list<non-empty-list<Appointment>> $visits
     */
    public static function visits(array $visits, DateTimeImmutable $now): string
    {
        $events = [];
        foreach ($visits as $members) {
            $labels = array_map(static fn (Appointment $member): string => French::serviceLabel($member->serviceName, $member->categoryName), $members);
            $events = [...$events, ...self::event($members[0]->visitId ?? $members[0]->id, implode(' + ', $labels), $members[0]->startsAt, $members[count($members) - 1]->endsAt, $now)];
        }

        return self::file($events);
    }

    /**
     * Retire l'événement déjà ajouté : même UID, `METHOD:CANCEL`. La norme y
     * exige un organisateur.
     *
     * @param non-empty-list<Appointment> $members
     */
    public static function cancellation(array $members, DateTimeImmutable $now): string
    {
        return str_replace(
            ['METHOD:PUBLISH', 'STATUS:CONFIRMED'],
            ['METHOD:CANCEL', 'STATUS:CANCELLED' . "\r\n" . 'ORGANIZER:mailto:' . Contact::EMAIL],
            self::visits([$members], $now),
        );
    }

    /** @return list<string> */
    private static function event(string $uid, string $label, DateTimeImmutable $startsAt, DateTimeImmutable $endsAt, DateTimeImmutable $now): array
    {
        $description = implode("\n", [
            'Rendez-vous chez ' . Contact::NAME . '.',
            'Adresse : ' . Contact::ADDRESS,
            'Téléphone : ' . Contact::PHONE,
            'Mes rendez-vous : ' . Contact::WEBSITE . '/mes-rendez-vous',
        ]);

        return [
            'BEGIN:VEVENT',
            "UID:{$uid}@arbeaute-bulle.ch",
            'DTSTAMP:' . self::date($now),
            // Toujours plus grand : un déplacement ou une annulation remplace ce qui précède.
            'SEQUENCE:' . intdiv($now->getTimestamp(), 60),
            'DTSTART:' . self::date($startsAt),
            'DTEND:' . self::date($endsAt),
            'SUMMARY:' . self::escape($label . ' — ' . Contact::NAME),
            'LOCATION:' . self::escape(Contact::ADDRESS),
            'DESCRIPTION:' . self::escape($description),
            'STATUS:CONFIRMED',
            'TRANSP:OPAQUE',
            'END:VEVENT',
        ];
    }

    /** @param list<string> $events */
    private static function file(array $events): string
    {
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Arbeauté//Rendez-vous//FR',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            ...$events,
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
