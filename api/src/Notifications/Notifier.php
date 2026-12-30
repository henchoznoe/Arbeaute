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
    public function loginCode(string $customerId, string $email, string $greeting, string $code): ?string;

    /** Le code part à la nouvelle adresse : le recopier prouve qu'on la lit. */
    public function newEmailCode(string $customerId, string $newEmail, string $greeting, string $code): ?string;

    /** Prévient l'ancienne adresse, au cas où le changement ne viendrait pas de la personne. */
    public function emailChanged(string $customerId, string $oldEmail, string $greeting): ?string;

    /** @param array{name: string, priceCents: int, sessionCount: int, installmentCount: int, isInitialAppointment: bool}|null $package */
    public function appointmentConfirmed(Appointment $appointment, ?array $package = null): ?string;

    public function appointmentRescheduled(Appointment $appointment): ?string;

    public function appointmentCancelled(Appointment $appointment): ?string;

    /**
     * Les trois suivantes valent pour une visite entière ; un seul soin à une
     * seule date donne le même message que les méthodes ci-dessus.
     *
     * @param non-empty-list<non-empty-list<Appointment>> $visits par date
     */
    public function bookingConfirmed(array $visits): ?string;

    /** @param non-empty-list<Appointment> $members previousStartsAt renseigné */
    public function visitRescheduled(array $members): ?string;

    /**
     * @param non-empty-list<Appointment> $cancelled
     * @param list<Appointment> $kept
     * @param ?string $message le mot d'Arzu, placé avant le reste
     */
    public function visitCancelled(array $cancelled, array $kept, ?string $message = null): ?string;

    /**
     * Le mot d'Arzu aux personnes d'une journée, sans rien changer au rendez-vous.
     *
     * @param non-empty-list<Appointment> $members
     */
    public function dayMessage(array $members, string $message): ?string;

    /** Prévient Arzu, et accuse réception à la personne ; rend l'adresse de l'accusé. */
    public function lateRequestSubmitted(LateRequest $request, string $customerEmail, ?string $firstName, string $lastName, string $phone): ?string;

    /** @param list<Appointment> $appointments Une répétition créée par Arzu : un seul message pour toutes les dates. */
    public function appointmentSeriesConfirmed(array $appointments): ?string;

    public function lateRequestDeclined(LateRequest $request, string $customerEmail, ?string $firstName, string $lastName, ?string $declineReason): ?string;

    /** Personne n'a répondu à temps : la demande est close, il n'y a pas de rendez-vous. */
    public function lateRequestExpired(LateRequest $request, string $customerEmail, ?string $firstName, string $lastName): ?string;
}
