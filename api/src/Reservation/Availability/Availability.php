<?php

declare(strict_types=1);

namespace Arbeaute\Reservation\Availability;

use Arbeaute\Reservation\BookingSettings;
use Arbeaute\Reservation\LocalTime;
use DateTimeImmutable;

/**
 * Points d'entrée de `lib/reservation/availability.ts`. Chacun charge la base
 * une seule fois pour toute la plage demandée, puis calcule jour par jour en
 * mémoire. Les créneaux ne sont jamais mis en cache : un créneau périmé
 * produirait une double réservation.
 */
final readonly class Availability
{
    public function __construct(private WindowLoader $loader)
    {
    }

    /** @return list<Slot> */
    public function slotsForDay(WindowRequest $request, DateTimeImmutable $now, BookingSettings $settings): array
    {
        if (!LocalTime::isDateKey($request->fromDateKey)) {
            return [];
        }
        $window = $this->loader->load($request);

        return $window === null ? [] : AvailabilityCalculator::day($window, $request->fromDateKey, $now, $settings)->slots;
    }

    /** @return array<string, list<Slot>> */
    public function slotsByDate(WindowRequest $request, DateTimeImmutable $now, BookingSettings $settings): array
    {
        return array_map(static fn (DayAvailability $day): array => $day->slots, $this->availabilityByDate($request, $now, $settings));
    }

    /**
     * L'état éditorial de chaque jour pour le calendrier : « fermé » dépend des
     * horaires et exceptions, « complet » signifie que l'institut ouvre mais
     * qu'aucun créneau ne convient.
     *
     * @return array<string, DayAvailability>
     */
    public function availabilityByDate(WindowRequest $request, DateTimeImmutable $now, BookingSettings $settings): array
    {
        if (!self::validRange($request->fromDateKey, $request->toDateKey)) {
            return [];
        }
        $window = $this->loader->load($request);
        if ($window === null) {
            return [];
        }

        $days = [];
        foreach (LocalTime::dateKeysInRange($request->fromDateKey, $request->toDateKey) as $dateKey) {
            $days[$dateKey] = AvailabilityCalculator::day($window, $dateKey, $now, $settings);
        }

        return $days;
    }

    /**
     * « Le prochain créneau disponible » promet une réservation immédiate :
     * une heure sur demande n'en est pas une. La plage court jusqu'à l'horizon.
     */
    public function nextAvailable(WindowRequest $request, DateTimeImmutable $now, BookingSettings $settings): ?NextSlot
    {
        if (!LocalTime::isDateKey($request->fromDateKey)) {
            return null;
        }
        $max = LocalTime::bookingDateLimits($now, $settings->bookingHorizonMonths)['max'];
        if ($request->fromDateKey > $max) {
            return null;
        }

        $request = new WindowRequest($request->serviceId, $request->fromDateKey, $max, $request->excludeAppointmentIds, $request->timings, $request->withRealdeals, $request->validUntil, $request->busy);
        $window = $this->loader->load($request);
        if ($window === null) {
            return null;
        }

        foreach (LocalTime::dateKeysInRange($request->fromDateKey, $max) as $dateKey) {
            foreach (AvailabilityCalculator::day($window, $dateKey, $now, $settings)->slots as $slot) {
                if (!$slot->onRequest) {
                    return new NextSlot($dateKey, $slot);
                }
            }
        }

        return null;
    }

    /**
     * Les heures libres vues par l'administration, sans délai ni horizon : un
     * rendez-vous déplacé garde ses durées enregistrées, même pour un soin mis
     * de côté, et le quart d'heure reste la grille quelle que soit celle du
     * site public.
     *
     * @param list<string> $excludeAppointmentIds
     * @return array<string, DayAvailability>
     */
    public function adminAvailabilityByDate(array $excludeAppointmentIds, string $serviceId, ServiceTimings $timings, string $fromDateKey, string $toDateKey, DateTimeImmutable $now): array
    {
        if (!self::validRange($fromDateKey, $toDateKey)) {
            return [];
        }
        $window = $this->loader->load(new WindowRequest($serviceId, $fromDateKey, $toDateKey, $excludeAppointmentIds, $timings));
        if ($window === null) {
            return [];
        }

        $settings = new BookingSettings(slotIntervalMinutes: 15);
        $days = [];
        foreach (LocalTime::dateKeysInRange($fromDateKey, $toDateKey) as $dateKey) {
            $days[$dateKey] = AvailabilityCalculator::day($window, $dateKey, $now, $settings, admin: true);
        }

        return $days;
    }

    private static function validRange(string $from, string $to): bool
    {
        return LocalTime::isDateKey($from) && LocalTime::isDateKey($to) && $from <= $to;
    }
}
