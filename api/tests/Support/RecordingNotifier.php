<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Support;

use Arbeaute\Notifications\Notifier;
use Arbeaute\Reservation\Appointment;
use Arbeaute\Reservation\LateRequest;

/** Note chaque envoi demandé et rend l'adresse, comme le ferait la file d'envoi. */
final class RecordingNotifier implements Notifier
{
    /** @var list<string> */
    public array $sent = [];
    /** Le dernier code de connexion envoyé. */
    public string $loginCode = '';

    public function loginCode(string $customerId, string $email, string $greeting, string $code): string
    {
        $this->loginCode = $code;

        return $email;
    }

    public function newEmailCode(string $customerId, string $newEmail, string $greeting, string $code): string
    {
        $this->loginCode = $code;
        $this->sent[] = "new-email-code:{$newEmail}";

        return $newEmail;
    }

    public function emailChanged(string $customerId, string $oldEmail, string $greeting): string
    {
        $this->sent[] = "email-changed:{$oldEmail}";

        return $oldEmail;
    }

    public function appointmentConfirmed(Appointment $appointment, ?array $package = null): ?string
    {
        $this->sent[] = 'confirmed:' . ($package === null ? 'simple' : ($package['isInitialAppointment'] ? 'package-first' : 'package-session'));

        return $appointment->customerEmail;
    }

    public function appointmentRescheduled(Appointment $appointment): ?string
    {
        $this->sent[] = 'rescheduled';

        return $appointment->customerEmail;
    }

    public function appointmentCancelled(Appointment $appointment): ?string
    {
        $this->sent[] = 'cancelled';

        return $appointment->customerEmail;
    }

    public function bookingConfirmed(array $visits): ?string
    {
        $this->sent[] = 'booking:' . count($visits);

        return $visits[0][0]->customerEmail;
    }

    public function visitRescheduled(array $members): ?string
    {
        $this->sent[] = 'visit-rescheduled:' . count($members);

        return $members[0]->customerEmail;
    }

    public function visitCancelled(array $cancelled, array $kept, ?string $message = null): ?string
    {
        $this->sent[] = 'visit-cancelled:' . count($cancelled) . '/' . count($kept) . ($message === null ? '' : ":{$message}");

        return $cancelled[0]->customerEmail;
    }

    public function dayMessage(array $members, string $message): ?string
    {
        $this->sent[] = 'day-message:' . count($members) . ":{$message}";

        return $members[0]->customerEmail;
    }

    public function lateRequestSubmitted(LateRequest $request, string $customerEmail, ?string $firstName, string $lastName, string $phone): string
    {
        $this->sent[] = 'late-request';

        return $customerEmail;
    }

    public function appointmentSeriesConfirmed(array $appointments): ?string
    {
        $this->sent[] = 'series:' . count($appointments);

        return $appointments[0]->customerEmail ?? null;
    }

    public function lateRequestDeclined(LateRequest $request, string $customerEmail, ?string $firstName, string $lastName, ?string $declineReason): string
    {
        $this->sent[] = 'late-request-declined';

        return $customerEmail;
    }

    public function lateRequestExpired(LateRequest $request, string $customerEmail, ?string $firstName, string $lastName): string
    {
        $this->sent[] = "late-request-expired:{$customerEmail}";

        return $customerEmail;
    }
}
