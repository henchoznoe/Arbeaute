<?php

declare(strict_types=1);

namespace Arbeaute\Reservation\Availability;

use Arbeaute\Reservation\BookingSettings;
use Arbeaute\Reservation\LocalTime;
use DateTimeImmutable;

/**
 * Port de `computeAvailabilityForDay` : calcul pur, aucune requête, tout vient
 * de la fenêtre déjà chargée. Les instants sont manipulés en millisecondes.
 */
final class AvailabilityCalculator
{
    private const int MINUTE = 60_000;
    private const int HOUR = 3_600_000;

    public static function day(
        AvailabilityWindow $window,
        string $dateKey,
        DateTimeImmutable $now,
        BookingSettings $settings,
        bool $admin = false,
    ): DayAvailability {
        if ($window->validUntil !== null && $window->validUntil !== '' && $dateKey > $window->validUntil) {
            return DayAvailability::closed();
        }
        if (!LocalTime::isDateKey($dateKey)) {
            return DayAvailability::closed();
        }

        $service = $window->service;
        $bounds = LocalTime::localDayBounds($dateKey);
        $dayStart = LocalTime::toMilliseconds($bounds['start']);
        $dayEnd = LocalTime::toMilliseconds($bounds['end']);
        $dayOfWeek = LocalTime::localDayOfWeek($dateKey);

        $exceptionsToday = [];
        foreach ($window->exceptions as $exception) {
            $start = LocalTime::toMilliseconds($exception->startsAt);
            $end = LocalTime::toMilliseconds($exception->endsAt);
            if ($start < $dayEnd && $end > $dayStart) {
                $exceptionsToday[] = ['opens' => $exception->opens, 'start' => $start, 'end' => $end];
            }
        }

        $openings = [];
        foreach ($window->weekly as $range) {
            if ($range->dayOfWeek === $dayOfWeek) {
                $openings[] = [
                    LocalTime::toMilliseconds(LocalTime::localDateMinuteToUtc($dateKey, $range->startMinute)),
                    LocalTime::toMilliseconds(LocalTime::localDateMinuteToUtc($dateKey, $range->endMinute)),
                ];
            }
        }
        foreach ($exceptionsToday as $exception) {
            if ($exception['opens']) {
                $openings[] = [max($exception['start'], $dayStart), min($exception['end'], $dayEnd)];
            }
        }
        $openings = self::merge($openings);
        if ($openings === []) {
            return DayAvailability::closed();
        }

        $unavailable = [];
        foreach ($exceptionsToday as $exception) {
            if (!$exception['opens']) {
                $unavailable[] = [$exception['start'], $exception['end']];
            }
        }
        $unavailable = self::merge($unavailable);

        $hasUnblockedOpening = false;
        foreach ($openings as $opening) {
            $covered = false;
            foreach ($unavailable as $closure) {
                if ($closure[0] <= $opening[0] && $closure[1] >= $opening[1]) {
                    $covered = true;
                    break;
                }
            }
            if (!$covered) {
                $hasUnblockedOpening = true;
                break;
            }
        }
        if (!$hasUnblockedOpening) {
            return DayAvailability::closed();
        }

        $blocked = $unavailable;
        $booked = [];
        foreach ($window->appointments as $appointment) {
            $booked[] = [
                LocalTime::toMilliseconds($appointment->startsAt),
                LocalTime::toMilliseconds($appointment->endsAt),
            ];
        }
        $blocked = [...$blocked, ...$booked];

        $nowMs = LocalTime::toMilliseconds($now);
        $earliest = $nowMs + $settings->minBookingNoticeHours * self::HOUR;
        // Sans les demandes de dernière minute, le plancher est le délai lui-même.
        $floor = $settings->lateRequestsEnabled ? $nowMs + $settings->lateRequestFloorHours * self::HOUR : $earliest;
        $latest = LocalTime::toMilliseconds(LocalTime::bookingDateLimits($now, $settings->bookingHorizonMonths)['latest']);

        /** @var array<string, Slot> $slots indexés par début : le jour du passage à l'heure d'hiver répète une heure */
        $slots = [];
        $interval = max(1, $settings->slotIntervalMinutes);
        for ($minute = 0; $minute < 24 * 60; $minute += $interval) {
            $startsAtInstant = LocalTime::localDateMinuteToUtc($dateKey, $minute);
            $startsAt = LocalTime::toMilliseconds($startsAtInstant);
            $endsAt = $startsAt + $service->durationMinutes * self::MINUTE;

            // L'horizon et le plancher sont des filtres durs : au-delà et en
            // deçà, rien n'est proposé, pas même sur demande.
            if ($admin ? $startsAt <= $nowMs : ($startsAt < $floor || $startsAt > $latest)) {
                continue;
            }
            if (!self::anyContains($openings, $startsAt, $endsAt)) {
                continue;
            }
            if (self::anyOverlaps($blocked, $startsAt, $endsAt)) {
                continue;
            }

            $iso = LocalTime::toIso($startsAtInstant);
            $slots[$iso] = new Slot($iso, LocalTime::formatSlotTime($startsAtInstant), !$admin && $startsAt < $earliest, self::touches($booked, $startsAt, $endsAt, $interval * self::MINUTE));
        }

        $slots = array_values($slots);
        $hasOpen = false;
        foreach ($slots as $slot) {
            if (!$slot->onRequest) {
                $hasOpen = true;
                break;
            }
        }

        // Une journée qui n'a plus que des heures sur demande n'est ni
        // disponible ni complète.
        $state = $hasOpen ? DayState::Available : ($slots !== [] ? DayState::OnRequest : DayState::Full);

        return new DayAvailability($state, $slots);
    }

    /**
     * @param list<array{int, int}> $intervals
     * @return list<array{int, int}>
     */
    private static function merge(array $intervals): array
    {
        $intervals = array_values(array_filter($intervals, static fn (array $interval): bool => $interval[0] < $interval[1]));
        usort($intervals, static fn (array $first, array $second): int => $first[0] <=> $second[0]);

        $merged = [];
        foreach ($intervals as $interval) {
            $last = count($merged) - 1;
            if ($last < 0 || $interval[0] > $merged[$last][1]) {
                $merged[] = $interval;
            } elseif ($interval[1] > $merged[$last][1]) {
                $merged[$last][1] = $interval[1];
            }
        }

        return $merged;
    }

    /** @param list<array{int, int}> $intervals */
    private static function anyContains(array $intervals, int $start, int $end): bool
    {
        foreach ($intervals as $interval) {
            if ($start >= $interval[0] && $end <= $interval[1]) {
                return true;
            }
        }

        return false;
    }

    /**
     * Le trou laissé avant ou après un rendez-vous est plus court que le pas des
     * heures proposées : aucune heure de la grille ne ferait mieux.
     *
     * @param list<array{int, int}> $booked
     */
    private static function touches(array $booked, int $start, int $end, int $step): bool
    {
        foreach ($booked as [$from, $to]) {
            if (($start >= $to && $start - $to < $step) || ($from >= $end && $from - $end < $step)) {
                return true;
            }
        }

        return false;
    }

    /** @param list<array{int, int}> $intervals */
    private static function anyOverlaps(array $intervals, int $start, int $end): bool
    {
        foreach ($intervals as $interval) {
            if ($interval[0] < $end && $interval[1] > $start) {
                return true;
            }
        }

        return false;
    }
}
