<?php

declare(strict_types=1);

namespace Arbeaute\Notifications;

use Arbeaute\Reservation\Appointment;
use Arbeaute\Reservation\LateRequest;

/**
 * Les e-mails transactionnels. Chaque méthode met l'envoi en file et rend
 * l'adresse prévenue, ou `null` si rien ne part : l'écran le dit tel quel.
 * Un envoi ne bloque jamais une réservation, et son échec ne l'annule pas.
 */
interface Notifier
{
    /** @param array{name: string, priceCents: int, sessionCount: int, installmentCount: int, isInitialAppointment: bool}|null $package */
    public function appointmentConfirmed(Appointment $appointment, ?array $package = null): ?string;

    public function appointmentRescheduled(Appointment $appointment): ?string;

    public function appointmentCancelled(Appointment $appointment): ?string;

    /** Prévient Arzu, et accuse réception à la personne ; rend l'adresse de l'accusé. */
    public function lateRequestSubmitted(LateRequest $request, string $customerEmail, ?string $firstName, string $lastName, string $phone): ?string;

    /** @param list<Appointment> $appointments Une répétition créée par Arzu : un seul message pour toutes les dates. */
    public function appointmentSeriesConfirmed(array $appointments): ?string;

    public function lateRequestDeclined(LateRequest $request, string $customerEmail, ?string $firstName, string $lastName, ?string $declineReason): ?string;
}
