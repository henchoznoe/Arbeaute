<?php

declare(strict_types=1);

namespace Arbeaute\Notifications;

use Arbeaute\Config;
use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Mail\Outbox;
use Arbeaute\Mail\Templates;
use Arbeaute\Reservation\Appointment;
use Arbeaute\Reservation\Calendar;
use Arbeaute\Reservation\LateRequest;
use Arbeaute\Support\Clock;
use Arbeaute\Support\French;
use Closure;
use PDO;
use Throwable;

/**
 * Port de `lib/email/notifications.ts` et `late-request-notifications.ts` :
 * prépare chaque message et le met en file. `index.php` vide la file une fois
 * la réponse partie ; le cron `outbox` rattrape le reste.
 *
 * Le contexte du forfait est retrouvé ici depuis la séance liée au
 * rendez-vous : chaque appelant, public comme administration, l'obtient sans
 * avoir à le fournir.
 *
 * @phpstan-import-type AppointmentMail from Templates
 * @phpstan-import-type PackageContext from Templates
 */
final class MailNotifier implements Notifier
{
    private bool $queued = false;

    /** @param Closure(): PDO $pdo */
    public function __construct(private readonly Closure $pdo, private readonly Config $config, private readonly Clock $clock)
    {
    }

    /** Vrai si cette requête a mis au moins un message en file. */
    public function hasQueued(): bool
    {
        return $this->queued;
    }

    public function appointmentConfirmed(Appointment $appointment, ?array $package = null): ?string
    {
        return $this->forAppointment($appointment, 'BOOKING_CONFIRMATION', $package);
    }

    public function appointmentRescheduled(Appointment $appointment): ?string
    {
        return $this->forAppointment($appointment, 'BOOKING_RESCHEDULED');
    }

    public function appointmentCancelled(Appointment $appointment): ?string
    {
        return $this->forAppointment($appointment, 'BOOKING_CANCELLED');
    }

    /**
     * Un seul message pour toute la série, rattaché au premier rendez-vous ;
     * sans pièce jointe, une seule occurrence dans l'agenda induirait en erreur.
     */
    public function appointmentSeriesConfirmed(array $appointments): ?string
    {
        $first = $appointments[0] ?? null;
        if ($first === null) {
            return null;
        }
        if (count($appointments) === 1) {
            return $this->appointmentConfirmed($first);
        }
        if (!$this->config->emailsEnabled() || $first->customerEmail === null) {
            return null;
        }
        $mail = Templates::series(self::mailData($first, $this->packageContext($first->id)), array_map(static fn (Appointment $appointment): \DateTimeImmutable => $appointment->startsAt, $appointments), $this->config->siteOrigin);

        return $this->queue('BOOKING_CONFIRMATION', $first->customerEmail, $mail, $first->id);
    }

    public function lateRequestSubmitted(LateRequest $request, string $customerEmail, ?string $firstName, string $lastName, string $phone): ?string
    {
        if (!$this->config->emailsEnabled()) {
            return null;
        }
        $data = self::requestData($request, $customerEmail, $firstName, $lastName, $phone);
        // Sans boîte de l'institut, la demande reste visible dans « Demandes ».
        if ($this->config->adminNotificationEmail !== '') {
            $this->queue('LATE_REQUEST_SUBMITTED', $this->config->adminNotificationEmail, Templates::lateRequestSubmitted($data, $this->config->siteOrigin));
        }

        return $this->queue('LATE_REQUEST_RECEIVED', $customerEmail, Templates::lateRequestReceived($data, $this->config->siteOrigin));
    }

    public function lateRequestDeclined(LateRequest $request, string $customerEmail, ?string $firstName, string $lastName, ?string $declineReason): ?string
    {
        if (!$this->config->emailsEnabled()) {
            return null;
        }

        return $this->queue('LATE_REQUEST_DECLINED', $customerEmail, Templates::lateRequestDeclined(self::requestData($request, $customerEmail, $firstName, $lastName, ''), $declineReason, $this->config->siteOrigin));
    }

    /**
     * Le message d'un rendez-vous, reconstruit depuis la base : sert aussi au
     * renvoi depuis « E-mails envoyés ».
     *
     * @param PackageContext|null $package
     * @return array{mail: array{subject: string, text: string, html: string}, attachments: list<array{filename: string, contentType: string, content: string}>}
     */
    public function buildForAppointment(Appointment $appointment, string $kind, ?array $package = null): array
    {
        $package ??= $this->packageContext($appointment->id);
        $data = self::mailData($appointment, $package);
        $site = $this->config->siteOrigin;
        $mail = match ($kind) {
            'BOOKING_RESCHEDULED' => Templates::rescheduled($data, $site),
            'BOOKING_CANCELLED' => Templates::cancelled($data, $site),
            default => Templates::confirmation($data, $site),
        };
        // Un rendez-vous annulé n'a plus rien à mettre dans un agenda.
        $attachments = [];
        if ($kind !== 'BOOKING_CANCELLED') {
            try {
                $label = ($package === null ? '' : $package['name'] . ' — ') . $data['serviceLabel'];
                $attachments[] = ['filename' => 'rendez-vous.ics', 'contentType' => 'text/calendar; charset=utf-8; method=PUBLISH', 'content' => Calendar::appointment($appointment->id, $label, $appointment->startsAt, $appointment->endsAt, $this->clock->now())];
            } catch (Throwable) {
                // Un message sans pièce jointe vaut mieux qu'un message qui ne part pas.
            }
        }

        return ['mail' => $mail, 'attachments' => $attachments];
    }

    /** @return PackageContext|null */
    public function packageContext(string $appointmentId): ?array
    {
        $row = Sql::rows(
            ($this->pdo)(),
            'SELECT cp.packageNameSnapshot, cp.packagePriceCents, cp.sessionCountSnapshot, cp.installmentCount, cp.revenueAppointmentId
               FROM package_session ps JOIN customer_package cp ON cp.id = ps.customerPackageId WHERE ps.appointmentId = ?',
            [$appointmentId],
        )[0] ?? null;

        return $row === null ? null : [
            'name' => Row::string($row, 'packageNameSnapshot'),
            'priceCents' => Row::int($row, 'packagePriceCents'),
            'sessionCount' => Row::int($row, 'sessionCountSnapshot'),
            'installmentCount' => Row::int($row, 'installmentCount'),
            'isInitialAppointment' => Row::nullableString($row, 'revenueAppointmentId') === $appointmentId,
        ];
    }

    /**
     * @param PackageContext|null $package
     * @return AppointmentMail
     */
    public static function mailData(Appointment $appointment, ?array $package): array
    {
        return [
            'customerFirstName' => $appointment->customerFirstName,
            'customerLastName' => $appointment->customerLastName,
            'serviceLabel' => French::serviceLabel($appointment->serviceName, $appointment->categoryName),
            'startsAt' => $appointment->startsAt,
            'endsAt' => $appointment->endsAt,
            'priceCents' => $appointment->priceCents,
            'hasRealdeals' => $appointment->hasRealdeals,
            'previousStartsAt' => $appointment->previousStartsAt,
            'customerEmail' => $appointment->customerEmail,
            'package' => $package,
        ];
    }

    /** @param PackageContext|null $package */
    private function forAppointment(Appointment $appointment, string $kind, ?array $package = null): ?string
    {
        // Sans envoi configuré, rien n'est mis en file : l'écran de confirmation
        // s'appuie sur cette réponse pour ne pas promettre un e-mail qui ne part pas.
        if (!$this->config->emailsEnabled() || $appointment->customerEmail === null) {
            return null;
        }
        $built = $this->buildForAppointment($appointment, $kind, $package);

        return $this->queue($kind, $appointment->customerEmail, $built['mail'], $appointment->id, $built['attachments']);
    }

    /**
     * @param array{subject: string, text: string, html: string} $mail
     * @param list<array{filename: string, contentType: string, content: string}> $attachments
     */
    private function queue(string $kind, string $to, array $mail, ?string $appointmentId = null, array $attachments = []): string
    {
        Outbox::queue(($this->pdo)(), $kind, $to, $mail, $appointmentId, $attachments);
        $this->queued = true;

        return $to;
    }

    /** @return array{customerFirstName: ?string, customerLastName: string, customerPhone: string, serviceLabel: string, requestedStartsAt: \DateTimeImmutable, priceCents: int, hasRealdeals: bool, comment: ?string, customerEmail: ?string} */
    private static function requestData(LateRequest $request, string $email, ?string $firstName, string $lastName, string $phone): array
    {
        return [
            'customerFirstName' => $firstName,
            'customerLastName' => $lastName,
            'customerPhone' => $phone,
            'serviceLabel' => French::serviceLabel($request->serviceName, $request->categoryName),
            'requestedStartsAt' => $request->requestedStartsAt,
            'priceCents' => $request->priceCents,
            'hasRealdeals' => $request->hasRealdeals,
            'comment' => $request->comment,
            'customerEmail' => $email,
        ];
    }
}
