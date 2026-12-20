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
}
