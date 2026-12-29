<?php

declare(strict_types=1);

namespace Arbeaute\Http\Controller;

use Arbeaute\Admin\AdminAvailability;
use Arbeaute\Admin\AdminDay;
use Arbeaute\Audit\Audit;
use Arbeaute\Http\Input;
use Arbeaute\Http\InvalidInput;
use Arbeaute\Http\Json;
use Arbeaute\Http\Services;
use Arbeaute\Reservation\Appointment;
use Arbeaute\Reservation\LocalTime;
use Arbeaute\Support\French;
use DateTimeImmutable;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/** « Prévenir une journée » : en cas de maladie, tout le monde d'un geste. */
final readonly class AdminDayController
{
    private const int MESSAGE_LENGTH = 500;

    public function __construct(private Services $services)
    {
    }

    public function day(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $now = $this->services->clock->now();
        $today = LocalTime::localDateKey($now);
        $date = $request->getQueryParams()['date'] ?? null;
        $date = is_string($date) && LocalTime::isDateKey($date) ? max($date, $today) : $today;

        return Json::write($response, [
            'ok' => true,
            'today' => $today,
            'date' => $date,
            'emailsEnabled' => $this->services->config->emailsEnabled(),
            'visits' => array_map(static fn (array $visit): array => [
                'id' => $visit[0]->id,
                'startsAt' => LocalTime::toIso($visit[0]->startsAt),
                'name' => self::name($visit[0]),
                'hasEmail' => $visit[0]->customerEmail !== null,
                'serviceLabels' => array_map(static fn (Appointment $member): string => French::serviceLabel($member->serviceName, $member->categoryName), $visit),
            ], AdminDay::visits($this->services->pdo(), $date, $now)),
        ]);
    }

    public function notify(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $now = $this->services->clock->now();
        try {
            $input = Input::from($request);
            $date = $input->string('date', 10);
            $cancels = match ($input->string('action', 8)) {
                'cancel' => true,
                'write' => false,
                default => throw new InvalidInput('action'),
            };
            $message = $input->optionalString('message', self::MESSAGE_LENGTH);
            $closes = $cancels && $input->bool('closeDay');
            $ids = $input->value('appointmentIds');
        } catch (InvalidInput) {
            return Json::write($response, ['ok' => false, 'message' => 'Le message est trop long, ou un choix manque. Vérifiez, puis réessayez.'], 400);
        }
        if (!LocalTime::isDateKey($date) || !is_array($ids) || (!$cancels && $message === null)) {
            return Json::write($response, ['ok' => false, 'message' => 'Écrivez un message et choisissez au moins une personne.'], 400);
        }

        $pdo = $this->services->pdo();
        // D'abord fermer : une heure libérée ne doit pas être reprise aussitôt en ligne.
        if ($closes) {
            AdminAvailability::closeDay($pdo, $date, 'Absence', $this->quarterBefore($now));
        }
        $visits = array_values(array_filter(AdminDay::visits($pdo, $date, $now), static fn (array $visit): bool => in_array($visit[0]->id, $ids, true)));
        $sent = 0;
        $toCall = [];
        $results = $cancels ? AdminDay::cancel($pdo, $visits, $now) : array_map(static fn (array $visit): array => ['cancelled' => $visit, 'kept' => []], $visits);
        foreach ($results as ['cancelled' => $members, 'kept' => $kept]) {
            if ($this->send($members, $kept, $cancels, $message) !== null) {
                $sent++;
                // Une annulation a déjà sa ligne ; un simple message n'en avait aucune.
                if (!$cancels) {
                    Audit::write($pdo, 'ADMIN', 'admin', 'APPOINTMENT', $members[0]->id, 'MESSAGE_SENT', $members[0]->serviceName, after: ['startsAt' => LocalTime::toIso($members[0]->startsAt)]);
                }
            } else {
                $toCall[] = ['name' => self::name($members[0]), 'phone' => $members[0]->customerPhone];
            }
        }
        $count = count($results);
        if ($count === 0 && !$closes) {
            return Json::write($response, ['ok' => false, 'message' => 'Ces rendez-vous ont changé entre-temps. Rechargez la page.'], 409);
        }
        $parts = [
            ...($cancels && $count > 0 ? [$count === 1 ? '1 rendez-vous est annulé.' : "{$count} rendez-vous sont annulés."] : []),
            ...($sent > 0 ? [$sent === 1 ? 'Un e-mail part.' : "{$sent} e-mails partent."] : []),
            ...($closes ? ['La journée est fermée : personne ne peut plus réserver ce jour-là.'] : []),
        ];

        return Json::write($response, ['ok' => true, 'message' => implode(' ', $parts), 'toCall' => $toCall]);
    }

    /**
     * @param non-empty-list<Appointment> $members
     * @param list<Appointment> $kept
     */
    private function send(array $members, array $kept, bool $cancelled, ?string $message): ?string
    {
        try {
            return $cancelled
                ? $this->services->notifier->visitCancelled($members, $kept, $message)
                : $this->services->notifier->dayMessage($members, (string) $message);
        } catch (Throwable $exception) {
            error_log('notification.failed: ' . $exception::class);

            return null;
        }
    }

    /** L'agenda se lit par quarts d'heure : une fermeture ne commence pas à 10:07. */
    private function quarterBefore(DateTimeImmutable $now): DateTimeImmutable
    {
        return LocalTime::fromMilliseconds(intdiv(LocalTime::toMilliseconds($now), 900_000) * 900_000);
    }

    private static function name(Appointment $appointment): string
    {
        return trim("{$appointment->customerFirstName} {$appointment->customerLastName}");
    }
}
