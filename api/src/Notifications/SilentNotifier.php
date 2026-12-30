<?php

declare(strict_types=1);

namespace Arbeaute\Notifications;

use Arbeaute\Reservation\Appointment;
use Arbeaute\Reservation\LateRequest;

/**
 * Sans configuration SMTP, rien ne part et le site fonctionne normalement,
 * comme la version Next.js sans clé Resend.
 */
final class SilentNotifier implements Notifier
{
    public function loginCode(string $customerId, string $email, string $greeting, string $code): ?string
    {
        return null;
    }

    public function newEmailCode(string $customerId, string $newEmail, string $greeting, string $code): ?string
    {
        return null;
    }

    public function emailChanged(string $customerId, string $oldEmail, string $greeting): ?string
    {
        return null;
    }

    public function appointmentConfirmed(Appointment $appointment, ?array $package = null): ?string
    {
        return null;
    }

    public function appointmentRescheduled(Appointment $appointment): ?string
    {
        return null;
    }

    public function appointmentCancelled(Appointment $appointment): ?string
    {
        return null;
    }

    public function bookingConfirmed(array $visits): ?string
    {
        return null;
    }

    public function visitRescheduled(array $members): ?string
    {
        return null;
    }

    public function visitCancelled(array $cancelled, array $kept, ?string $message = null): ?string
    {
        return null;
    }

    public function dayMessage(array $members, string $message): ?string
    {
        return null;
    }

    public function lateRequestSubmitted(LateRequest $request, string $customerEmail, ?string $firstName, string $lastName, string $phone): ?string
    {
        return null;
    }

    public function appointmentSeriesConfirmed(array $appointments): ?string
    {
        return null;
    }

    public function lateRequestDeclined(LateRequest $request, string $customerEmail, ?string $firstName, string $lastName, ?string $declineReason): ?string
    {
        return null;
    }

    public function lateRequestExpired(LateRequest $request, string $customerEmail, ?string $firstName, string $lastName): ?string
    {
        return null;
    }
}
