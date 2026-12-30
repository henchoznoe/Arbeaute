<?php

declare(strict_types=1);

namespace Arbeaute\Notifications;

use Arbeaute\Config;
use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Http\Session\Sessions;
use Arbeaute\Mail\Outbox;
use Arbeaute\Mail\Templates;
use Arbeaute\Reservation\Appointment;
use Arbeaute\Reservation\Calendar;
use Arbeaute\Reservation\LateRequest;
use Arbeaute\Reservation\Visit;
use Arbeaute\Security\LoginCodes;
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
 * @phpstan-import-type VisitMail from Templates
 *
 * @phpstan-type Built array{mail: array{subject: string, text: string, html: string}, attachments: list<array{filename: string, contentType: string, content: string}>}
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

    public function loginCode(string $customerId, string $email, string $greeting, string $code): ?string
    {
        return $this->config->emailsEnabled()
            ? $this->queue('LOGIN_CODE', $email, Templates::loginCode($greeting, $code, LoginCodes::VALID_MINUTES, $this->config->siteOrigin), customerId: $customerId)
            : null;
    }

    public function newEmailCode(string $customerId, string $newEmail, string $greeting, string $code): ?string
    {
        return $this->config->emailsEnabled()
            ? $this->queue('LOGIN_CODE', $newEmail, Templates::newEmailCode($greeting, $code, LoginCodes::VALID_MINUTES, $this->config->siteOrigin), customerId: $customerId)
            : null;
    }

    public function emailChanged(string $customerId, string $oldEmail, string $greeting): ?string
    {
        return $this->config->emailsEnabled()
            ? $this->queue('EMAIL_CHANGED', $oldEmail, Templates::emailChanged($greeting, $this->config->siteOrigin), customerId: $customerId)
            : null;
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
        $mail = Templates::series($this->mailData($first, $this->packageContext($first->id)), array_map(static fn (Appointment $appointment): \DateTimeImmutable => $appointment->startsAt, $appointments), $this->config->siteOrigin);

        return $this->queue('BOOKING_CONFIRMATION', $first->customerEmail, $mail, $first->id, customerId: $first->customerId);
    }

    public function bookingConfirmed(array $visits): ?string
    {
        usort($visits, static fn (array $a, array $b): int => $a[0]->startsAt <=> $b[0]->startsAt);

        return $this->send('BOOKING_CONFIRMATION', $visits[0][0], fn (): array => $this->buildBooking($visits));
    }

    public function visitRescheduled(array $members): ?string
    {
        return $this->send('BOOKING_RESCHEDULED', $members[0], fn (): array => $this->buildRescheduled($members));
    }

    public function visitCancelled(array $cancelled, array $kept, ?string $message = null): ?string
    {
        return $this->send('BOOKING_CANCELLED', $cancelled[0], fn (): array => $this->buildCancelled($cancelled, $kept, $message));
    }

    public function dayMessage(array $members, string $message): ?string
    {
        return $this->send('DAY_MESSAGE', $members[0], fn (): array => [
            'mail' => Templates::dayMessage($this->visitData($members), $message, $this->config->siteOrigin),
            'attachments' => [],
        ]);
    }

    public function lateRequestSubmitted(LateRequest $request, string $customerEmail, ?string $firstName, string $lastName, string $phone): ?string
    {
        if (!$this->config->emailsEnabled()) {
            return null;
        }
        $data = $this->requestData($request, $customerEmail, $firstName, $lastName, $phone);
        // Sans boîte de l'institut, la demande reste visible dans « Demandes ».
        if ($this->config->adminNotificationEmail !== '') {
            $this->queue('LATE_REQUEST_SUBMITTED', $this->config->adminNotificationEmail, Templates::lateRequestSubmitted($data, $this->config->siteOrigin));
        }

        return $this->queue('LATE_REQUEST_RECEIVED', $customerEmail, Templates::lateRequestReceived($data, $this->config->siteOrigin), customerId: $request->customerId);
    }

    public function lateRequestDeclined(LateRequest $request, string $customerEmail, ?string $firstName, string $lastName, ?string $declineReason): ?string
    {
        if (!$this->config->emailsEnabled()) {
            return null;
        }

        return $this->queue('LATE_REQUEST_DECLINED', $customerEmail, Templates::lateRequestDeclined($this->requestData($request, $customerEmail, $firstName, $lastName, ''), $declineReason, $this->config->siteOrigin), customerId: $request->customerId);
    }

    public function lateRequestExpired(LateRequest $request, string $customerEmail, ?string $firstName, string $lastName): ?string
    {
        if (!$this->config->emailsEnabled()) {
            return null;
        }

        return $this->queue('LATE_REQUEST_EXPIRED', $customerEmail, Templates::lateRequestExpired($this->requestData($request, $customerEmail, $firstName, $lastName, ''), $this->config->siteOrigin), customerId: $request->customerId);
    }

    /**
     * Le message d'un rendez-vous, reconstruit depuis la base : sert aussi au
     * renvoi depuis « E-mails envoyés ».
     *
     * @param PackageContext|null $package
     * @return Built
     */
    public function buildForAppointment(Appointment $appointment, string $kind, ?array $package = null): array
    {
        $package ??= $this->packageContext($appointment->id);
        $data = $this->mailData($appointment, $package);
        $site = $this->config->siteOrigin;
        $mail = match ($kind) {
            'BOOKING_RESCHEDULED' => Templates::rescheduled($data, $site),
            'BOOKING_CANCELLED' => Templates::cancelled($data, $site),
            default => Templates::confirmation($data, $site),
        };
        if ($kind === 'BOOKING_CANCELLED') {
            return ['mail' => $mail, 'attachments' => $this->cancellationFile([$appointment], [])];
        }
        $label = ($package === null ? '' : $package['name'] . ' — ') . $data['serviceLabel'];
        $attachments = self::calendarFile(fn (): string => Calendar::appointment($appointment->visitId ?? $appointment->id, $label, $appointment->startsAt, $appointment->endsAt, $this->clock->now()));

        return ['mail' => $mail, 'attachments' => $attachments];
    }

    /**
     * @param non-empty-list<non-empty-list<Appointment>> $visits par date
     * @return Built
     */
    public function buildBooking(array $visits): array
    {
        if (count($visits) === 1 && count($visits[0]) === 1) {
            return $this->buildForAppointment($visits[0][0], 'BOOKING_CONFIRMATION');
        }

        return [
            'mail' => Templates::booking(array_map($this->visitData(...), $visits), $this->config->siteOrigin),
            'attachments' => self::calendarFile(fn (): string => Calendar::visits($visits, $this->clock->now())),
        ];
    }

    /**
     * @param non-empty-list<Appointment> $members
     * @return Built
     */
    public function buildRescheduled(array $members): array
    {
        if (count($members) === 1) {
            return $this->buildForAppointment($members[0], 'BOOKING_RESCHEDULED');
        }

        return [
            'mail' => Templates::visitRescheduled($this->visitData($members), $this->config->siteOrigin),
            'attachments' => self::calendarFile(fn (): string => Calendar::visits([$members], $this->clock->now())),
        ];
    }

    /**
     * @param non-empty-list<Appointment> $members
     * @param bool $eve le second rappel, la veille
     * @return array{subject: string, text: string, html: string}
     */
    public function buildReminder(array $members, ?\DateTimeImmutable $changeDeadline, bool $eve = false): array
    {
        return count($members) === 1
            ? Templates::reminder($this->mailData($members[0], $this->packageContext($members[0]->id)), $changeDeadline, $this->config->siteOrigin, $eve)
            : Templates::visitReminder($this->visitData($members), $changeDeadline, $this->config->siteOrigin, $eve);
    }

    /**
     * @param non-empty-list<Appointment> $cancelled
     * @param list<Appointment> $kept
     * @return Built
     */
    public function buildCancelled(array $cancelled, array $kept, ?string $message = null): array
    {
        $data = fn (Appointment $appointment): array => $this->mailData($appointment, $this->packageContext($appointment->id));

        return ['mail' => Templates::visitCancelled(array_map($data, $cancelled), array_map($data, $kept), $this->config->siteOrigin, $message), 'attachments' => $this->cancellationFile($cancelled, $kept)];
    }

    /**
     * Ce qui met l'agenda à jour : l'événement retiré, ou la visite telle
     * qu'elle reste. Un soin annulé garde l'identifiant de sa visite.
     *
     * @param non-empty-list<Appointment> $cancelled
     * @param list<Appointment> $kept
     * @return list<array{filename: string, contentType: string, content: string}>
     */
    private function cancellationFile(array $cancelled, array $kept): array
    {
        $now = $this->clock->now();

        return $kept === []
            ? self::calendarFile(static fn (): string => Calendar::cancellation($cancelled, $now), 'annulation.ics', 'CANCEL')
            : self::calendarFile(static fn (): string => Calendar::visits([$kept], $now));
    }

    /**
     * Le prix de la visite ne compte pas les soins couverts par un forfait.
     *
     * @param non-empty-list<Appointment> $members
     * @return VisitMail
     */
    private function visitData(array $members): array
    {
        $services = [];
        $paid = [];
        foreach ($members as $member) {
            $package = $this->packageContext($member->id);
            $services[] = $this->mailData($member, $package);
            if ($package === null) {
                $paid[] = $member;
            }
        }
        $price = $paid === [] ? null : Visit::priceLabel($paid);
        if ($price !== null && $price !== Visit::FREE && !in_array(true, array_column($paid, 'hasRealdeals'), true)) {
            $price .= ', à payer sur place';
        }

        return ['services' => $services, 'price' => $price];
    }

    /**
     * @param Closure(): string $content
     * @return list<array{filename: string, contentType: string, content: string}>
     */
    private static function calendarFile(Closure $content, string $filename = 'rendez-vous.ics', string $method = 'PUBLISH'): array
    {
        try {
            return [['filename' => $filename, 'contentType' => "text/calendar; charset=utf-8; method={$method}", 'content' => $content()]];
        } catch (Throwable) {
            // Un message sans pièce jointe vaut mieux qu'un message qui ne part pas.
            return [];
        }
    }

    /**
     * Rattaché au premier soin ; rien ne part sans envoi configuré ni adresse.
     *
     * @param Closure(): Built $build
     */
    private function send(string $kind, Appointment $first, Closure $build): ?string
    {
        if (!$this->config->emailsEnabled() || $first->customerEmail === null) {
            return null;
        }
        $built = $build();

        return $this->queue($kind, $first->customerEmail, $built['mail'], $first->id, $built['attachments'], $first->customerId);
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
    private function mailData(Appointment $appointment, ?array $package): array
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
            'manageUrl' => $this->manageUrl($appointment->customerId, $appointment->customerEmail),
            'package' => $package,
            'consentFormUrl' => $this->consentFormUrl($appointment->serviceId),
        ];
    }

    /** Un lien et non une pièce jointe : c'est toujours la dernière version. */
    private function consentFormUrl(string $serviceId): ?string
    {
        $url = Row::nullableString(Sql::rows(($this->pdo)(), 'SELECT consentFormUrl FROM service WHERE id = ?', [$serviceId])[0] ?? ['consentFormUrl' => null], 'consentFormUrl');

        return $url !== null && str_starts_with($url, '/') ? $this->config->siteOrigin . $url : $url;
    }

    /**
     * Le lien personnel vers « Mes rendez-vous ». Il ouvre l'espace : il ne part
     * qu'à l'adresse actuelle de la personne, jamais à une ancienne.
     */
    private function manageUrl(?string $customerId, ?string $email): string
    {
        $page = $this->config->siteOrigin . '/mes-rendez-vous';
        $version = Sql::rows(($this->pdo)(), 'SELECT identityVersion FROM customer WHERE id = ? AND email = ? AND anonymizedAt IS NULL', [$customerId, $email])[0] ?? null;
        if ($customerId === null || $version === null || strlen($this->config->customerSessionSecret) < 32) {
            return $page;
        }

        return $page . '/connexion?jeton=' . Sessions::linkToken($customerId, Row::int($version, 'identityVersion'), $this->config->customerSessionSecret, $this->clock->now());
    }

    /** @param PackageContext|null $package */
    private function forAppointment(Appointment $appointment, string $kind, ?array $package = null): ?string
    {
        // L'écran de confirmation s'appuie sur cette réponse pour ne pas promettre
        // un e-mail qui ne part pas.
        return $this->send($kind, $appointment, fn (): array => $this->buildForAppointment($appointment, $kind, $package));
    }

    /**
     * @param array{subject: string, text: string, html: string} $mail
     * @param list<array{filename: string, contentType: string, content: string}> $attachments
     */
    private function queue(string $kind, string $to, array $mail, ?string $appointmentId = null, array $attachments = [], ?string $customerId = null): string
    {
        Outbox::queue(($this->pdo)(), $kind, $to, $mail, $appointmentId, $attachments, customerId: $customerId);
        $this->queued = true;

        return $to;
    }

    /** @return array{customerFirstName: ?string, customerLastName: string, customerPhone: string, serviceLabel: string, requestedStartsAt: \DateTimeImmutable, answerBy: \DateTimeImmutable, priceCents: int, hasRealdeals: bool, comment: ?string, manageUrl: string} */
    private function requestData(LateRequest $request, string $email, ?string $firstName, string $lastName, string $phone): array
    {
        return [
            'customerFirstName' => $firstName,
            'customerLastName' => $lastName,
            'customerPhone' => $phone,
            'serviceLabel' => French::serviceLabel($request->serviceName, $request->categoryName),
            'requestedStartsAt' => $request->requestedStartsAt,
            'answerBy' => $request->answerBy(),
            'priceCents' => $request->priceCents,
            'hasRealdeals' => $request->hasRealdeals,
            'comment' => $request->comment,
            'manageUrl' => $this->manageUrl($request->customerId, $email),
        ];
    }
}
