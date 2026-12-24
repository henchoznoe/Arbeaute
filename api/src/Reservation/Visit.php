<?php

declare(strict_types=1);

namespace Arbeaute\Reservation;

use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Reservation\Availability\ServiceTimings;
use Arbeaute\Reservation\Availability\WindowRequest;
use Arbeaute\Support\French;
use DateTimeImmutable;
use PDO;

/** Une visite : les soins d'une même venue, enchaînés. */
final class Visit
{
    public const int MAX_SERVICES = 3;
    public const int MAX_VISITS = 4;

    /**
     * Les soins dans l'ordre des choix ; `null` dès que l'un n'est pas
     * réservable, bon Realdeals compris.
     *
     * @param non-empty-list<array{serviceId: string, hasRealdeals: bool}> $choices
     * @return non-empty-list<BookableService>|null
     */
    public static function services(PDO $pdo, array $choices): ?array
    {
        $services = [];
        foreach ($choices as $choice) {
            $service = BookableService::find($pdo, $choice['serviceId'], $choice['hasRealdeals']);
            if ($service === null || ($choice['hasRealdeals'] && ($service->realdealsValidUntil ?? '') === '')) {
                return null;
            }
            $services[] = $service;
        }

        return $services;
    }

    /**
     * Échéance la plus proche parmi les soins pris avec un bon.
     *
     * @param list<BookableService> $services dans l'ordre des choix
     * @param list<array{serviceId: string, hasRealdeals: bool}> $choices
     */
    public static function validUntil(array $services, array $choices): ?string
    {
        $dates = [];
        foreach ($services as $index => $service) {
            if ($choices[$index]['hasRealdeals'] && $service->realdealsValidUntil !== null) {
                $dates[] = $service->realdealsValidUntil;
            }
        }

        return $dates === [] ? null : min($dates);
    }

    /**
     * La visite vue comme un seul soin : la préparation du premier, le
     * rangement du dernier, et tout le reste dans la durée.
     *
     * @param non-empty-list<ServiceTimings> $services
     */
    public static function timings(array $services): ServiceTimings
    {
        $offsets = self::offsets($services);
        $last = $services[count($services) - 1];

        return new ServiceTimings(
            $offsets[count($offsets) - 1] + $last->durationMinutes,
            $services[0]->preparationMinutes,
            $last->cleanupMinutes,
        );
    }

    /**
     * Décalage du début de chaque soin, en minutes.
     *
     * @param list<ServiceTimings> $services
     * @return list<int>
     */
    public static function offsets(array $services): array
    {
        $offsets = [];
        $end = null;
        $cleanup = 0;
        foreach ($services as $service) {
            $offset = $end === null ? 0 : $end + $cleanup + $service->preparationMinutes;
            $offsets[] = $offset;
            $end = $offset + $service->durationMinutes;
            $cleanup = $service->cleanupMinutes;
        }

        return $offsets;
    }

    /**
     * Le trigger contrôle chaque ligne écrite contre les autres : les soins qui
     * avancent dans le temps s'écrivent du dernier au premier, puis les autres
     * dans l'ordre, pour ne jamais passer sur un soin pas encore déplacé.
     *
     * @param list<array{from: DateTimeImmutable, to: DateTimeImmutable}> $moves par heure de départ
     * @return list<int>
     */
    public static function writeOrder(array $moves): array
    {
        $later = [];
        $others = [];
        foreach ($moves as $index => $move) {
            if ($move['to'] > $move['from']) {
                array_unshift($later, $index);
            } else {
                $others[] = $index;
            }
        }

        return [...$later, ...$others];
    }

    /**
     * Soins confirmés de la même visite, par heure. Un soin annulé ou manqué n'y
     * est pas, même celui passé en argument : la liste est vide s'il n'en reste
     * aucun. Un rendez-vous sans visite est rendu tel quel, quel que soit son
     * état, et `$forUpdate` ne le verrouille pas.
     *
     * @return list<Appointment>
     */
    public static function members(PDO $pdo, Appointment $appointment, bool $forUpdate = false): array
    {
        if ($appointment->visitId === null) {
            return [$appointment];
        }
        $rows = Sql::rows(
            $pdo,
            "SELECT a.*, c.name AS categoryName FROM appointment a
               JOIN service s ON s.id = a.serviceId
               LEFT JOIN service_category c ON c.id = s.categoryId
              WHERE a.visitId = ? AND a.status = 'CONFIRMED'
              ORDER BY a.startsAt" . ($forUpdate ? ' FOR UPDATE' : ''),
            [$appointment->visitId],
        );

        return array_map(Appointment::fromRow(...), $rows);
    }

    /**
     * Les membres qui appartiennent au même client : Arzu peut avoir réattribué
     * un soin de la visite à quelqu'un d'autre.
     *
     * @return list<Appointment>
     */
    public static function ownMembers(PDO $pdo, Appointment $appointment, bool $forUpdate = false): array
    {
        return array_values(array_filter(
            self::members($pdo, $appointment, $forUpdate),
            static fn (Appointment $member): bool => $member->customerId === $appointment->customerId,
        ));
    }

    /**
     * Les heures où déplacer une visite ; `null` si un soin n'est plus
     * réservable. Un soin seul sans bon suit les durées du catalogue ; sinon
     * comptent les durées enregistrées et l'échéance la plus proche des bons.
     *
     * @param non-empty-list<Appointment> $members par heure
     */
    public static function moveRequest(PDO $pdo, array $members, string $from, string $to): ?WindowRequest
    {
        $first = $members[0];
        $ids = array_column($members, 'id');
        if (count($members) === 1 && !$first->hasRealdeals) {
            return new WindowRequest($first->serviceId, $from, $to, $ids);
        }

        $validUntil = [];
        foreach ($members as $member) {
            // Fournir les durées fait sauter le contrôle du chargeur : il se refait ici.
            if (!$member->hasRealdeals && BookableService::find($pdo, $member->serviceId, false) === null) {
                return null;
            }
            if ($member->hasRealdeals && $member->realdealsValidUntil !== null) {
                $validUntil[] = $member->realdealsValidUntil;
            }
        }
        $timings = self::timings(array_map(static fn (Appointment $member): ServiceTimings => $member->timingsFromSnapshot(), $members));

        return new WindowRequest($first->serviceId, $from, $to, $ids, $timings, validUntil: $validUntil === [] ? null : min($validUntil));
    }

    /**
     * Soins confirmés d'une visite, par son identifiant.
     *
     * @return list<Appointment>
     */
    public static function membersOf(PDO $pdo, string $visitId): array
    {
        $any = Sql::rows($pdo, 'SELECT id FROM appointment WHERE visitId = ? LIMIT 1', [$visitId])[0] ?? null;
        $appointment = $any === null ? null : Appointment::find($pdo, Row::string($any, 'id'));

        return $appointment === null ? [] : self::members($pdo, $appointment);
    }

    /** @param non-empty-list<Appointment> $members */
    public static function priceLabel(array $members): string
    {
        $paid = array_filter($members, static fn (Appointment $member): bool => !$member->hasRealdeals);
        if ($paid === []) {
            return Realdeals::INSTRUCTION;
        }
        $price = French::price(array_sum(array_column($paid, 'priceCents')));

        return count($paid) === count($members) ? $price : "{$price}, et " . lcfirst(Realdeals::INSTRUCTION);
    }
}
