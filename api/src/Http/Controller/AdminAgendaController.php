<?php

declare(strict_types=1);

namespace Arbeaute\Http\Controller;

use Arbeaute\Admin\AdminAppointments;
use Arbeaute\Admin\AdminException;
use Arbeaute\Admin\AdminSeriesException;
use Arbeaute\Admin\Conflicts;
use Arbeaute\Admin\ServiceOptions;
use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Http\Input;
use Arbeaute\Http\InvalidInput;
use Arbeaute\Http\Json;
use Arbeaute\Http\Services;
use Arbeaute\Packages\PackageRules;
use Arbeaute\Reservation\Appointment;
use Arbeaute\Reservation\Customers;
use Arbeaute\Reservation\Identity;
use Arbeaute\Reservation\LateRequest;
use Arbeaute\Reservation\LateRequestException;
use Arbeaute\Reservation\LateRequests;
use Arbeaute\Reservation\LocalTime;
use Arbeaute\Reservation\Visit;
use DateTimeImmutable;
use InvalidArgumentException;
use PDO;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/**
 * Port de `lib/actions/admin-agenda.ts`, `admin-reschedule.ts` et
 * `admin-late-requests.ts`, avec les lectures des écrans correspondants.
 * Mêmes messages et mêmes formes de réponse que les actions serveur.
 */
final readonly class AdminAgendaController
{
    private const string QUARTER_ONLY = 'L’heure doit tomber sur un quart d’heure : 9:00, 9:15, 9:30 ou 9:45.';
    private const string MISSING_CONTACT = 'Indiquez l’e-mail et le téléphone : ils servent à envoyer la confirmation et à retrouver le rendez-vous.';
    private const string INVALID_FORM = 'Certaines informations sont incomplètes ou mal formées. Corrigez les champs signalés, puis réessayez.';
    private const string INVALID_IDENTITY = 'L’adresse e-mail ou le numéro de téléphone n’est pas au bon format. Corrigez-les, puis réessayez.';
    private const string INVALID_SERIES = 'Les informations de la répétition sont incomplètes. Vérifiez le nombre de rendez-vous et le rythme choisi.';
    private const string REQUEST_UNKNOWN = 'Cette demande n’a pas pu être identifiée. Rechargez la page, puis recommencez.';
    private const string REQUEST_DECIDED = 'Cette demande a déjà reçu une réponse. Rechargez la page.';

    public function __construct(private Services $services)
    {
    }

    /**
     * Ce que pré-remplit « Nouveau rendez-vous » : la date, l'heure touchée dans
     * l'agenda s'il y en a une, les soins, et la personne reprise d'un
     * rendez-vous à dupliquer, d'une fiche ou d'un forfait.
     */
    public function newForm(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $pdo = $this->services->pdo();
        $now = $this->services->clock->now();
        $query = $request->getQueryParams();
        $param = static fn (string $name): ?string => isset($query[$name]) && is_string($query[$name]) && $query[$name] !== '' ? $query[$name] : null;
        $today = LocalTime::localDateKey($now);
        $date = $param('date') !== null && LocalTime::isDateKey((string) $param('date')) ? (string) $param('date') : $today;
        $time = $param('time');
        if ($time !== null && !self::isQuarterTime($time)) {
            $time = null;
        }

        $prefill = null;
        $mode = 'empty';
        $package = null;
        $services = null;
        $serviceId = null;
        $hasRealdeals = false;
        if (($packageId = $param('customerPackageId')) !== null) {
            $row = Sql::rows($pdo, "SELECT cp.*, c.firstName, c.lastName, c.email, c.phone FROM customer_package cp JOIN customer c ON c.id = cp.customerId WHERE cp.id = ? AND cp.status = 'ACTIVE'", [$packageId])[0] ?? null;
            if ($row === null) {
                return Json::write($response, ['ok' => false], 404);
            }
            $states = array_map(static fn (array $r): string => Row::string($r, 'creditState'), Sql::rows($pdo, 'SELECT creditState FROM package_session WHERE customerPackageId = ?', [$packageId]));
            $credits = PackageRules::creditSummary(Row::int($row, 'sessionCountSnapshot'), $states);
            $validity = Row::nullableString($row, 'validityStartsAt');
            $override = Row::nullableString($row, 'expiresAtOverride');
            $expiry = PackageRules::expiry($validity === null ? null : LocalTime::fromDatabase($validity), Row::int($row, 'validityMonthsSnapshot'), $override === null ? null : LocalTime::fromDatabase($override));
            if ($credits['remaining'] === 0 || ($expiry !== null && $expiry <= $now)) {
                return Json::write($response, ['ok' => false], 404);
            }
            $mode = 'package';
            $package = ['id' => $packageId, 'name' => Row::string($row, 'packageNameSnapshot'), 'remainingCredits' => $credits['remaining']];
            $prefill = self::person($row, 'firstName', 'lastName', 'email', 'phone');
            $services = array_map(static fn (array $service): array => [
                ...$service,
                'name' => $service['isArchived'] ? $service['name'] . ' — retiré du catalogue' : $service['name'],
            ], ServiceOptions::forPackage($pdo, $packageId));
        } elseif (($duplicateId = $param('duplicate')) !== null) {
            $row = Sql::rows($pdo, 'SELECT serviceId, hasRealdeals, customerFirstName, customerLastName, customerEmail, customerPhone FROM appointment WHERE id = ?', [$duplicateId])[0] ?? null;
            if ($row !== null) {
                $mode = 'duplicate';
                $serviceId = Row::string($row, 'serviceId');
                $hasRealdeals = Row::bool($row, 'hasRealdeals');
                $prefill = self::person($row, 'customerFirstName', 'customerLastName', 'customerEmail', 'customerPhone');
            }
        } elseif (($customerId = $param('customerId')) !== null) {
            $row = Sql::rows($pdo, 'SELECT firstName, lastName, email, phone FROM customer WHERE id = ? AND anonymizedAt IS NULL', [$customerId])[0] ?? null;
            if ($row !== null) {
                $mode = 'customer';
                $prefill = self::person($row, 'firstName', 'lastName', 'email', 'phone');
            }
        }
        $services ??= ServiceOptions::bookable($pdo);
        if ($serviceId === null && count($services) === 1) {
            $serviceId = $services[0]['id'];
        }

        return Json::write($response, [
            'ok' => true,
            'mode' => $mode,
            'today' => $today,
            'date' => $date,
            'time' => $time,
            'services' => $services,
            'package' => $package,
            'appointment' => [
                'serviceId' => $serviceId,
                'customerPackageId' => $package['id'] ?? null,
                'hasRealdeals' => $hasRealdeals,
                'packageName' => $package['name'] ?? null,
                'remainingPackageCredits' => $package['remainingCredits'] ?? null,
                ...($prefill ?? []),
            ],
        ]);
    }

    public function create(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return $this->save($request, $response, null);
    }

    /** @param array<string, string> $args */
    public function update(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        return $this->save($request, $response, $args['id'] ?? '');
    }

    /** @param array<string, string> $args */
    public function cancel(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        try {
            ['cancelled' => $cancelled, 'kept' => $kept] = AdminAppointments::cancel($this->services->pdo(), $args['id'] ?? '', $this->services->clock->now(), Input::from($request)->value('scope') === 'visit');
        } catch (AdminException) {
            return Json::write($response, ['ok' => false, 'message' => 'Ce rendez-vous ne peut plus être modifié : il a déjà été annulé, ou il est passé.'], 409);
        }
        $recipient = $this->notifySafely(fn (): ?string => count($cancelled) === 1 && $kept === []
            ? $this->services->notifier->appointmentCancelled($cancelled[0])
            : $this->services->notifier->visitCancelled($cancelled, $kept));

        return Json::write($response, ['ok' => true, 'message' => ($kept === [] ? 'Le rendez-vous a été annulé.' : 'Le soin a été annulé. Le reste du rendez-vous est maintenu.') . self::notification($recipient, true)]);
    }

    public function previewSeries(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $input = $this->seriesInput($request);
        if (is_string($input)) {
            return Json::write($response, ['ok' => false, 'message' => $input], 400);
        }
        try {
            $preview = AdminAppointments::previewSeries($this->services->pdo(), $input);
        } catch (AdminException) {
            return Json::write($response, ['ok' => false, 'message' => 'Les dates n’ont pas pu être calculées. Vérifiez la date de départ, puis réessayez.'], 400);
        }
        $count = $preview['conflictCount'];

        return Json::write($response, [
            'ok' => true,
            'message' => $count > 0
                ? $count . ' occurrence' . ($count > 1 ? 's sont en conflit.' : ' est en conflit.')
                : count($preview['occurrences']) . ' occurrences vérifiées.',
            'preview' => $preview,
        ]);
    }

    public function createSeries(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $input = $this->seriesInput($request);
        if (is_string($input)) {
            return Json::write($response, ['ok' => false, 'message' => $input], 400);
        }
        try {
            $appointments = AdminAppointments::createSeries($this->services->pdo(), $input, $this->services->clock->now());
        } catch (AdminSeriesException $exception) {
            return Json::write($response, [
                'ok' => false,
                'message' => $exception->reason === AdminSeriesException::CONFLICT
                    ? 'La répétition a changé : au moins une date se superpose à un autre rendez-vous. Relancez la vérification.'
                    : 'Confirmez la création des rendez-vous placés hors ouverture.',
                'preview' => $exception->preview,
                'needsOutsideHoursConfirmation' => $exception->reason === AdminSeriesException::OUTSIDE_HOURS,
            ], 409);
        } catch (AdminException $exception) {
            return Json::write($response, [
                'ok' => false,
                'message' => $exception->reason === AdminException::PACKAGE_UNAVAILABLE
                    ? 'Cette série dépasse le solde ou la date de validité du forfait.'
                    : 'Aucun rendez-vous n’a été créé. Corrigez les dates signalées, puis relancez la vérification.',
            ], 409);
        }
        $recipient = $this->notifySafely(fn (): ?string => $this->services->notifier->appointmentSeriesConfirmed($appointments));

        return Json::write($response, ['ok' => true, 'message' => count($appointments) . ' rendez-vous ont été créés.' . self::notification($recipient, true)]);
    }

    /** Sept jours d'heures libres pour un soin et ceux de `?with=`, à partir de `?date=` et jamais avant aujourd'hui. */
    public function freeHours(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $now = $this->services->clock->now();
        $query = $request->getQueryParams();
        $serviceId = $query['serviceId'] ?? null;
        $date = $query['date'] ?? null;
        if (!is_string($serviceId) || !is_string($date) || !LocalTime::isDateKey($date)) {
            return Json::write($response, ['ok' => false], 400);
        }
        $with = is_string($query['with'] ?? null) && $query['with'] !== '' ? explode(',', $query['with']) : [];
        if (count($with) >= Visit::MAX_SERVICES) {
            return Json::write($response, ['ok' => false], 400);
        }
        $from = max($date, LocalTime::localDateKey($now));
        $days = AdminAppointments::freeDays($this->services->pdo(), [$serviceId, ...$with], $from, LocalTime::addLocalDays($from, 6), $now);

        return $days === null
            ? Json::write($response, ['ok' => false], 404)
            : Json::write($response, ['ok' => true, 'from' => $from, 'days' => $days]);
    }

    /**
     * L'écran « Déplacer » : sept jours d'heures à partir de `?date=` (le jour
     * du rendez-vous, jamais avant aujourd'hui), et les superpositions actuelles.
     * `?scope=visit` : pour toute la visite, d'après son heure d'arrivée.
     *
     * @param array<string, string> $args
     */
    public function rescheduleOptions(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $pdo = $this->services->pdo();
        $now = $this->services->clock->now();
        $appointment = Appointment::find($pdo, $args['id'] ?? '');
        if ($appointment === null) {
            return Json::write($response, ['ok' => false], 404);
        }
        if ($appointment->status !== 'CONFIRMED') {
            return Json::write($response, ['ok' => true, 'confirmed' => false]);
        }
        $query = $request->getQueryParams();
        $members = ($query['scope'] ?? null) === 'visit' ? Visit::ownMembers($pdo, $appointment) : [$appointment];
        if ($members === []) {
            return Json::write($response, ['ok' => true, 'confirmed' => false]);
        }
        $today = LocalTime::localDateKey($now);
        $current = LocalTime::localDateKey($members[0]->startsAt);
        $requested = $query['date'] ?? null;
        $from = is_string($requested) && LocalTime::isDateKey($requested) ? max($requested, $today) : max($current, $today);
        $days = AdminAppointments::rescheduleDays($pdo, $members, $from, LocalTime::addLocalDays($from, 6), $now);

        return Json::write($response, [
            'ok' => true,
            'confirmed' => true,
            'today' => $today,
            'from' => $from,
            'emailExpected' => $appointment->customerEmail !== null && $this->services->config->emailsEnabled(),
            'appointment' => [
                'id' => $appointment->id,
                'startsAt' => LocalTime::toIso($appointment->startsAt),
                'endsAt' => LocalTime::toIso($appointment->endsAt),
                'customerFirstName' => $appointment->customerFirstName,
                'customerLastName' => $appointment->customerLastName,
                'customerPhone' => $appointment->customerPhone,
                'serviceNameSnapshot' => $appointment->serviceName,
                'serviceDurationMinutes' => $appointment->durationMinutes,
                'servicePriceCents' => $appointment->priceCents,
                'hasRealdeals' => $appointment->hasRealdeals,
            ],
            'visitStartsAt' => LocalTime::toIso($members[0]->startsAt),
            'conflicts' => self::conflictsWith($pdo, array_column($members, 'id')),
            'days' => $days,
        ]);
    }

    /**
     * Les rendez-vous qui se superposent à ces soins, chacun une fois ; entre
     * soins d'une même visite, rien n'est signalé.
     *
     * @param non-empty-list<string> $ids
     * @return list<array{name: string, startsAt: string, endsAt: string}>
     */
    private static function conflictsWith(PDO $pdo, array $ids): array
    {
        $marks = implode(', ', array_fill(0, count($ids), '?'));
        $rows = Sql::rows(
            $pdo,
            "SELECT id, startsAt, endsAt, status, customerFirstName, customerLastName FROM appointment a
              WHERE status = 'CONFIRMED' AND EXISTS (
                SELECT 1 FROM appointment m WHERE m.id IN ({$marks}) AND a.startsAt < m.endsAt AND a.endsAt > m.startsAt)",
            $ids,
        );
        $intervals = [];
        $names = [];
        foreach ($rows as $row) {
            $id = Row::string($row, 'id');
            $intervals[] = [
                'id' => $id,
                'startsAt' => LocalTime::fromDatabase(Row::string($row, 'startsAt')),
                'endsAt' => LocalTime::fromDatabase(Row::string($row, 'endsAt')),
                'status' => Row::string($row, 'status'),
            ];
            $names[$id] = [
                'name' => trim((Row::nullableString($row, 'customerFirstName') ?? '') . ' ' . Row::string($row, 'customerLastName')),
                'startsAt' => self::iso($row, 'startsAt'),
                'endsAt' => self::iso($row, 'endsAt'),
            ];
        }
        $conflicts = [];
        foreach (Conflicts::find($intervals) as $conflict) {
            $others = array_values(array_diff([$conflict['firstId'], $conflict['secondId']], $ids));
            if (count($others) === 1) {
                $conflicts[$others[0]] = $names[$others[0]];
            }
        }

        return array_values($conflicts);
    }

    /** @param array<string, string> $args */
    public function move(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        try {
            $input = Input::from($request);
            $expected = $input->instant('expectedStartsAt');
            $startsAt = $input->instant('startsAt');
        } catch (InvalidInput) {
            return Json::write($response, ['ok' => false, 'message' => 'Choisissez une des heures proposées, puis réessayez.'], 400);
        }
        try {
            $moved = AdminAppointments::reschedule($this->services->pdo(), $args['id'] ?? '', $expected, $startsAt, $this->services->clock->now(), $input->value('scope') === 'visit');
        } catch (AdminException $exception) {
            return Json::write($response, [
                'ok' => false,
                'message' => match ($exception->reason) {
                    AdminException::CHANGED => 'Ce rendez-vous a changé. Les informations ont été actualisées : vérifiez-les avant de choisir une autre heure.',
                    AdminException::PACKAGE_UNAVAILABLE => 'Avec cette date, une séance tomberait après la fin du forfait. Choisissez une autre date, ou prolongez d’abord le forfait.',
                    default => 'Cette heure n’est plus disponible. Les propositions ont été actualisées : choisissez une autre heure.',
                },
            ], 409);
        }
        $recipient = $this->notifySafely(fn (): ?string => count($moved) === 1 ? $this->services->notifier->appointmentRescheduled($moved[0]) : $this->services->notifier->visitRescheduled($moved));

        return Json::write($response, [
            'ok' => true,
            'message' => $recipient !== null
                ? "Le rendez-vous est déplacé. Un e-mail part à {$recipient}."
                : 'Le rendez-vous est déplacé. Aucun e-mail ne part : appelez la personne pour lui donner la nouvelle heure.',
        ]);
    }

    /** Les superpositions à venir et les rendez-vous qu'elles touchent. */
    public function conflicts(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $pdo = $this->services->pdo();
        $upcoming = Conflicts::upcoming($pdo, $this->services->clock->now());
        $ids = array_values(array_unique(array_merge(...array_map(static fn (array $c): array => [$c['firstId'], $c['secondId']], $upcoming['conflicts']))));
        $rows = $ids === [] ? [] : Sql::rows(
            $pdo,
            'SELECT id, startsAt, endsAt, customerFirstName, customerLastName, customerPhone, serviceNameSnapshot FROM appointment WHERE id IN (' . implode(', ', array_fill(0, count($ids), '?')) . ') ORDER BY startsAt, id',
            $ids,
        );

        return Json::write($response, [
            'ok' => true,
            'groups' => $upcoming['groups'],
            'conflicts' => array_map(static fn (array $c): array => [
                'firstId' => $c['firstId'],
                'secondId' => $c['secondId'],
            ], $upcoming['conflicts']),
            'appointments' => array_map(static fn (array $row): array => [
                'id' => Row::string($row, 'id'),
                'startsAt' => self::iso($row, 'startsAt'),
                'endsAt' => self::iso($row, 'endsAt'),
                'customerFirstName' => Row::nullableString($row, 'customerFirstName'),
                'customerLastName' => Row::string($row, 'customerLastName'),
                'customerPhone' => Row::nullableString($row, 'customerPhone'),
                'serviceNameSnapshot' => Row::string($row, 'serviceNameSnapshot'),
            ], $rows),
        ]);
    }

    /** Les cinquante demandes les plus utiles : celles à décider, de la plus proche à la plus lointaine, puis les plus récentes. */
    public function lateRequests(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $now = $this->services->clock->now();
        $rows = Sql::rows(
            $this->services->pdo(),
            "SELECT r.id, r.requestedStartsAt, r.serviceNameSnapshot, r.serviceDurationMinutes, r.servicePriceCents, r.hasRealdeals, r.comment, r.status, " . LateRequest::ANSWER_BY_SQL . " AS answerBy,
                    c.name AS categoryName, cu.id AS customerId, cu.firstName, cu.lastName, cu.phone,
                    r.status = 'PENDING' AND " . LateRequest::ANSWER_BY_SQL . " > ? AS isWaiting
               FROM appointment_request r
               JOIN service s ON s.id = r.serviceId
               LEFT JOIN service_category c ON c.id = s.categoryId
               JOIN customer cu ON cu.id = r.customerId
              ORDER BY isWaiting DESC, IF(isWaiting, r.requestedStartsAt, NULL), r.requestedStartsAt DESC LIMIT 50",
            [LocalTime::toDatabase($now)],
        );

        return Json::write($response, [
            'ok' => true,
            'now' => LocalTime::toIso($now),
            'requests' => array_map(static fn (array $row): array => [
                'id' => Row::string($row, 'id'),
                'requestedStartsAt' => self::iso($row, 'requestedStartsAt'),
                'answerBy' => self::iso($row, 'answerBy'),
                'serviceNameSnapshot' => Row::string($row, 'serviceNameSnapshot'),
                'categoryName' => Row::nullableString($row, 'categoryName'),
                'serviceDurationMinutes' => Row::int($row, 'serviceDurationMinutes'),
                'servicePriceCents' => Row::int($row, 'servicePriceCents'),
                'hasRealdeals' => Row::bool($row, 'hasRealdeals'),
                'comment' => Row::nullableString($row, 'comment'),
                'status' => Row::string($row, 'status'),
                'customer' => [
                    'id' => Row::string($row, 'customerId'),
                    'firstName' => Row::nullableString($row, 'firstName'),
                    'lastName' => Row::string($row, 'lastName'),
                    'phone' => Row::string($row, 'phone'),
                ],
            ], $rows),
        ]);
    }

    /**
     * Accepte la demande : le rendez-vous est créé et la confirmation part.
     * C'est une confirmation ordinaire : le rendez-vous existe pour de bon.
     *
     * @param array<string, string> $args
     */
    public function acceptRequest(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        try {
            $accepted = (new LateRequests($this->services->pdo()))->accept($args['id'] ?? '', $this->services->clock->now());
        } catch (LateRequestException $exception) {
            return Json::write($response, ['ok' => false, 'message' => match ($exception->reason) {
                'OVERLAP' => 'Cette heure se superpose à un rendez-vous existant. Déplacez l’autre rendez-vous, ou refusez la demande.',
                'ALREADY_DECIDED' => self::REQUEST_DECIDED,
                'EXPIRED' => 'Il est trop tard pour accepter cette demande. Appelez la personne si vous pouvez encore la recevoir.',
                default => self::REQUEST_UNKNOWN,
            }], 409);
        }
        $recipient = $this->notifySafely(fn (): ?string => $this->services->notifier->appointmentConfirmed($accepted['appointment']));

        return Json::write($response, [
            'ok' => true,
            'message' => $recipient !== null ? "Le rendez-vous est créé. La confirmation part à {$recipient}." : 'Le rendez-vous est créé.',
            'appointmentId' => $accepted['appointment']->id,
        ]);
    }

    /**
     * Refuse la demande ; le message part avec le motif s'il y en a un.
     *
     * @param array<string, string> $args
     */
    public function declineRequest(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        try {
            $reason = Input::from($request)->optionalString('declineReason', 500);
        } catch (InvalidInput) {
            return Json::write($response, ['ok' => false, 'message' => self::REQUEST_UNKNOWN], 400);
        }
        $pdo = $this->services->pdo();
        try {
            $declined = (new LateRequests($pdo))->decline($args['id'] ?? '', $reason, $this->services->clock->now());
        } catch (LateRequestException $exception) {
            return Json::write($response, ['ok' => false, 'message' => $exception->reason === 'ALREADY_DECIDED' ? self::REQUEST_DECIDED : self::REQUEST_UNKNOWN], 409);
        }
        $customer = Customers::find($pdo, $declined->customerId);
        $recipient = $customer === null ? null : $this->notifySafely(
            fn (): ?string => $this->services->notifier->lateRequestDeclined($declined, $customer->email, $customer->firstName, $customer->lastName, $reason),
        );

        return Json::write($response, [
            'ok' => true,
            'message' => $recipient !== null ? "La demande est refusée. Le message part à {$recipient}." : 'La demande est refusée.',
        ]);
    }

    private function save(ServerRequestInterface $request, ResponseInterface $response, ?string $appointmentId): ResponseInterface
    {
        $form = $this->appointmentInput($request, $appointmentId);
        if (is_string($form)) {
            return Json::write($response, ['ok' => false, 'message' => $form], 400);
        }
        $extras = $appointmentId === null ? $this->extraServices($request, $form) : [];
        if ($extras === null) {
            return Json::write($response, ['ok' => false, 'message' => self::INVALID_FORM], 400);
        }
        $services = [['serviceId' => $form['serviceId'], 'hasRealdeals' => $form['hasRealdeals'], 'priceCents' => $form['priceCents']], ...$extras];
        $pdo = $this->services->pdo();
        try {
            $placement = $extras === []
                ? AdminAppointments::placement($pdo, $form['serviceId'], $form['startsAt'], $appointmentId)
                : AdminAppointments::visitPlacement($pdo, array_column($services, 'serviceId'), $form['startsAt']);
            $needsOutside = !$placement['insidePublicHours'] && !$form['acknowledgeOutsideHours'];
            $needsOverlap = $placement['conflictTime'] !== null && !$form['acknowledgeOverlap'];
            // Les deux réserves sont annoncées ensemble : Arzu confirme une fois.
            if ($needsOutside || $needsOverlap) {
                return Json::write($response, [
                    'ok' => false,
                    'message' => implode(' ', array_filter([
                        $needsOutside ? 'Ce rendez-vous tombe hors ouverture, ou se superpose à une fermeture.' : null,
                        $needsOverlap ? "Il se superpose au rendez-vous de {$placement['conflictTime']}." : null,
                    ])),
                    'needsOutsideHoursConfirmation' => $needsOutside,
                    'needsOverlapConfirmation' => $needsOverlap,
                ], 409);
            }
            if ($extras !== []) {
                $visit = AdminAppointments::createVisit($pdo, [...$form, 'services' => $services], $this->services->clock->now());
                $recipient = $this->notifySafely(fn (): ?string => $this->services->notifier->bookingConfirmed([$visit]));

                return Json::write($response, [
                    'ok' => true,
                    'message' => 'Le rendez-vous a été créé, avec ses ' . count($visit) . ' soins.' . self::notification($recipient, true),
                    'appointmentId' => $visit[0]->id,
                ]);
            }
            $saved = AdminAppointments::save($pdo, [...$form, 'appointmentId' => $appointmentId], $this->services->clock->now());
        } catch (AdminException $exception) {
            return Json::write($response, match ($exception->reason) {
                AdminException::OVERLAP => [
                    'ok' => false,
                    'message' => $exception->conflictTime !== null
                        ? "Cette heure se superpose au rendez-vous de {$exception->conflictTime}."
                        : 'Cette heure vient d’être prise par quelqu’un d’autre. Rafraîchissez la page pour voir l’agenda à jour.',
                    'needsOverlapConfirmation' => $exception->conflictTime !== null,
                ],
                AdminException::PACKAGE_UNAVAILABLE => ['ok' => false, 'message' => 'Ce forfait ne permet pas cette séance. Vérifiez le soin, les séances qui restent et la date de fin.'],
                default => ['ok' => false, 'message' => 'Le rendez-vous n’a pas pu être enregistré. Réessayez ; si cela recommence, notez l’heure et prévenez Noé.'],
            }, 409);
        }

        // Rectifier une orthographe ne déplace rien : seul un changement
        // d'horaire ou de soin justifie d'écrire à la personne.
        $appointment = $saved['appointment'];
        $previous = $saved['previous'];
        $change = $previous === null ? 'created' : ($previous['startsAt'] != $appointment->startsAt || $previous['serviceId'] !== $appointment->serviceId ? 'rescheduled' : 'unchanged');
        $recipient = match ($change) {
            'created' => $this->notifySafely(fn (): ?string => $this->services->notifier->appointmentConfirmed($appointment)),
            'rescheduled' => $this->notifySafely(fn (): ?string => $this->services->notifier->appointmentRescheduled($appointment)),
            default => null,
        };

        return Json::write($response, [
            'ok' => true,
            'message' => ($appointmentId !== null ? 'Le rendez-vous a été mis à jour.' : 'Le rendez-vous a été créé.') . self::notification($recipient, $change !== 'unchanged'),
            'appointmentId' => $appointment->id,
        ]);
    }

    /**
     * Les soins qui suivent le premier, deux au plus et jamais deux fois le
     * même ; `null` si la liste est illisible. Une séance de forfait reste seule.
     *
     * @param array{serviceId: string, customerPackageId: ?string, ...} $form
     * @return list<array{serviceId: string, hasRealdeals: bool, priceCents: ?int}>|null
     */
    private function extraServices(ServerRequestInterface $request, array $form): ?array
    {
        $body = $request->getParsedBody();
        $extras = is_array($body) ? $body['extraServices'] ?? [] : [];
        if ($extras === []) {
            return [];
        }
        if (!is_array($extras) || !array_is_list($extras) || count($extras) >= Visit::MAX_SERVICES || $form['customerPackageId'] !== null) {
            return null;
        }
        $services = [];
        foreach ($extras as $extra) {
            $id = is_array($extra) ? $extra['serviceId'] ?? null : null;
            $realdeals = is_array($extra) ? $extra['hasRealdeals'] ?? false : null;
            $price = is_array($extra) ? $extra['priceCents'] ?? null : null;
            if (!is_string($id) || $id === $form['serviceId'] || isset($services[$id]) || !is_bool($realdeals)
                || ($price !== null && (!is_int($price) || $price < 0 || $price > AdminController::MAX_PRICE_CENTS))) {
                return null;
            }
            $services[$id] = ['serviceId' => $id, 'hasRealdeals' => $realdeals, 'priceCents' => $price];
        }

        return array_values($services);
    }

    /**
     * @return array{customerPackageId: ?string, hasRealdeals: bool, serviceId: string, startsAt: DateTimeImmutable, firstName: ?string, lastName: string, email: string, phone: string, comment: ?string, acknowledgeOutsideHours: bool, acknowledgeOverlap: bool, priceCents: ?int}|string
     */
    private function appointmentInput(ServerRequestInterface $request, ?string $appointmentId = null): array|string
    {
        try {
            $input = Input::from($request);
            $email = $input->optionalString('email', 254);
            $phone = $input->optionalString('phone', 40);
            if ($email === null || $phone === null) {
                return self::MISSING_CONTACT;
            }
            $date = $input->string('date', 10);
            $time = $input->string('time', 5);
            $fields = [
                'customerPackageId' => $input->optionalString('customerPackageId', 191),
                'hasRealdeals' => $input->bool('hasRealdeals'),
                'serviceId' => $input->string('serviceId', 191),
                'firstName' => $input->optionalString('firstName', 100),
                'lastName' => $input->string('lastName', 100),
                'comment' => $input->optionalString('comment', 1000),
                'acknowledgeOutsideHours' => $input->bool('acknowledgeOutsideHours'),
                'acknowledgeOverlap' => $input->bool('acknowledgeOverlap'),
                'priceCents' => $input->value('priceCents') === null ? null : $input->int('priceCents'),
            ];
        } catch (InvalidInput) {
            return self::INVALID_FORM;
        }
        if (!LocalTime::isDateKey($date) || preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $time) !== 1
            || ($fields['priceCents'] !== null && ($fields['priceCents'] < 0 || $fields['priceCents'] > AdminController::MAX_PRICE_CENTS))) {
            return self::INVALID_FORM;
        }
        if (!self::isQuarterTime($time) && !$this->keepsTime($appointmentId, $date, $time)) {
            return self::QUARTER_ONLY;
        }
        try {
            $email = Identity::normalizeEmail($email);
            $phone = Identity::normalizePhone($phone);
        } catch (InvalidArgumentException) {
            return self::INVALID_IDENTITY;
        }

        return [
            ...$fields,
            'startsAt' => LocalTime::localDateMinuteToUtc($date, self::minute($time)),
            'email' => $email,
            'phone' => $phone,
        ];
    }

    /**
     * @return array{serviceId: string, customerPackageId: ?string, hasRealdeals: bool, date: string, minute: int, occurrenceCount: int, intervalWeeks: int, firstName: ?string, lastName: string, email: string, phone: string, comment: ?string, acknowledgeOutsideHours: bool, priceCents: ?int}|string
     */
    private function seriesInput(ServerRequestInterface $request): array|string
    {
        $form = $this->appointmentInput($request);
        if (is_string($form)) {
            return $form === self::QUARTER_ONLY ? $form : self::INVALID_SERIES;
        }
        try {
            $input = Input::from($request);
            $occurrences = $input->int('occurrenceCount');
            $interval = $input->int('intervalWeeks');
        } catch (InvalidInput) {
            return self::INVALID_SERIES;
        }
        if ($occurrences < 2 || $occurrences > AdminAppointments::MAX_SERIES_OCCURRENCES || $interval < 1 || $interval > AdminAppointments::MAX_SERIES_INTERVAL_WEEKS) {
            return self::INVALID_SERIES;
        }
        $local = $form['startsAt']->setTimezone(LocalTime::zone());

        return [
            'serviceId' => $form['serviceId'],
            'customerPackageId' => $form['customerPackageId'],
            'hasRealdeals' => $form['hasRealdeals'],
            'date' => $local->format('Y-m-d'),
            'minute' => (int) $local->format('G') * 60 + (int) $local->format('i'),
            'occurrenceCount' => $occurrences,
            'intervalWeeks' => $interval,
            'firstName' => $form['firstName'],
            'lastName' => $form['lastName'],
            'email' => $form['email'],
            'phone' => $form['phone'],
            'comment' => $form['comment'],
            'acknowledgeOutsideHours' => $form['acknowledgeOutsideHours'],
            'priceCents' => $form['priceCents'],
        ];
    }

    /**
     * La phrase qui suit « Le rendez-vous a été mis à jour ». Elle dit toujours
     * quelque chose : se taire laisserait croire qu'un message est parti.
     */
    private static function notification(?string $recipient, bool $expected): string
    {
        if (!$expected) {
            return '';
        }

        return $recipient !== null
            ? " Un e-mail part à {$recipient}."
            : ' Aucun e-mail ne part : appelez la personne pour la prévenir.';
    }

    private function notifySafely(callable $notify): ?string
    {
        try {
            $recipient = $notify();

            return is_string($recipient) ? $recipient : null;
        } catch (Throwable $exception) {
            error_log('notification.failed: ' . $exception::class);

            return null;
        }
    }

    /**
     * @param array<string, mixed> $row
     * @return array{firstName: string|null, lastName: string|null, email: string|null, phone: string|null}
     */
    private static function person(array $row, string $first, string $last, string $email, string $phone): array
    {
        return [
            'firstName' => Row::nullableString($row, $first),
            'lastName' => Row::nullableString($row, $last),
            'email' => Row::nullableString($row, $email),
            'phone' => Row::nullableString($row, $phone),
        ];
    }

    /**
     * Un soin enchaîné peut commencer à 14:20 : le garder tel quel doit rester
     * possible, pour corriger un numéro par exemple.
     */
    private function keepsTime(?string $appointmentId, string $date, string $time): bool
    {
        $current = $appointmentId === null ? null : Appointment::find($this->services->pdo(), $appointmentId);

        return $current !== null
            && LocalTime::localDateKey($current->startsAt) === $date
            && LocalTime::formatSlotTime($current->startsAt) === $time;
    }

    private static function isQuarterTime(string $time): bool
    {
        return preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $time) === 1 && self::minute($time) % 15 === 0;
    }

    private static function minute(string $time): int
    {
        return (int) substr($time, 0, 2) * 60 + (int) substr($time, 3, 2);
    }

    /** @param array<string, mixed> $row */
    private static function iso(array $row, string $column): string
    {
        return LocalTime::toIso(LocalTime::fromDatabase(Row::string($row, $column)));
    }
}
