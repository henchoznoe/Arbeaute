<?php

declare(strict_types=1);

namespace Arbeaute\Http\Controller;

use Arbeaute\Admin\AdminAccount;
use Arbeaute\Admin\AdminEmails;
use Arbeaute\Admin\AdminException;
use Arbeaute\Admin\AppointmentStatus;
use Arbeaute\Admin\AdminReport;
use Arbeaute\Admin\AdminSettings;
use Arbeaute\Admin\AdminSignIns;
use Arbeaute\Admin\Conflicts;
use Arbeaute\Admin\ServiceOptions;
use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Http\ClientIp;
use Arbeaute\Http\Input;
use Arbeaute\Http\InvalidInput;
use Arbeaute\Http\Json;
use Arbeaute\Http\Services;
use Arbeaute\Reservation\LateRequests;
use Arbeaute\Reservation\LocalTime;
use Arbeaute\Support\French;
use DateTimeImmutable;
use PDO;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/**
 * La connexion de l'institut et l'agenda d'Arzu.
 *
 * L'API renvoie les données brutes, dates en ISO UTC : la mise en forme de la
 * grille (colonnes, superpositions visibles, chiffres de la semaine) reste
 * dans les modules purs repris de la version Next.js, qui tournent dans le
 * navigateur.
 */
final readonly class AdminController
{
    public const string LOGIN_FAILED = 'Connexion impossible. Vérifiez le prénom et le mot de passe, ou réessayez plus tard.';
    private const string STATUS_INVALID = 'Ce changement n’est pas possible pour ce rendez-vous. Revenez à l’agenda et rouvrez-le.';
    private const string STATUS_OVERLAP = 'Cette heure se superpose maintenant à un autre rendez-vous confirmé. Déplacez-en un, puis réessayez.';
    private const string STATUS_PACKAGE = 'Cette séance ne peut plus revenir dans son forfait : il n’y reste aucune séance, ou il est terminé. Ajoutez plutôt un nouveau rendez-vous.';
    private const string STATUS_STALE = 'Ce rendez-vous a changé entre-temps. Revenez à l’agenda et rouvrez-le pour voir son état actuel.';
    private const string NOT_FOUND = 'Ce rendez-vous n’existe plus. Revenez à l’agenda.';
    public const int MAX_PRICE_CENTS = 10_000_000;
    private const int QUARTER_HOUR = 15 * 60 * 1000;

    /**
     * Ce qu'Arzu doit savoir avant d'ouvrir le rendez-vous, sur les alias `a`,
     * `s` et `cu`. Le premier rendez-vous est le premier connu du site : les
     * soins de la même visite, et ceux annulés ou manqués, ne comptent pas.
     */
    private const string MARKERS = "COALESCE(cu.allergies, '') <> '' AS hasAllergies,
        COALESCE(a.comment, '') <> '' AS hasComment,
        COALESCE(cu.preferences, '') <> '' OR COALESCE(cu.internalNote, '') <> '' AS hasNotes,
        s.consentFormUrl IS NOT NULL AS needsConsentForm,
        a.customerId IS NOT NULL AND NOT EXISTS (
            SELECT 1 FROM appointment e WHERE e.customerId = a.customerId AND e.status IN ('CONFIRMED', 'COMPLETED')
               AND e.startsAt < a.startsAt AND COALESCE(e.visitId, e.id) <> COALESCE(a.visitId, a.id)) AS isFirstVisit,
        (SELECT COUNT(DISTINCT COALESCE(m.visitId, m.id)) FROM appointment m
          WHERE m.customerId = a.customerId AND m.status = 'NO_SHOW' AND COALESCE(m.visitId, m.id) <> COALESCE(a.visitId, a.id)) AS absences";

    public function __construct(private Services $services)
    {
    }

    /** Un mot de passe par personne ; cinq essais par quart d'heure et par adresse IP. */
    public function signIn(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $authenticated = null;
        try {
            $input = Input::from($request);
            $account = AdminAccount::tryFrom($input->string('account', 16)) ?? throw new InvalidInput('account');
            $password = $input->secret('password', 256);
            $limit = $this->services->rateLimiter()->check('admin-login', ClientIp::of($request), 5, self::QUARTER_HOUR, $this->services->clock->now());
            if ($limit->allowed) {
                $authenticated = $this->passwordMatches($account, $password) ? $account : null;
                $this->recordSignIn($request, $account, $authenticated === null ? AdminSignIns::FAILED : AdminSignIns::SIGNED_IN);
            }
        } catch (InvalidInput) {
            // Même refus que pour un mauvais mot de passe.
        }

        if ($authenticated === null) {
            return Json::write($response, ['ok' => false, 'message' => self::LOGIN_FAILED], 401);
        }

        return $this->services->sessions()->withAdmin($response->withStatus(204), $authenticated);
    }

    /**
     * Comparaison en temps constant de deux empreintes de même longueur, comme
     * la version Next.js. Sans mot de passe configuré, la personne n'entre pas.
     */
    private function passwordMatches(AdminAccount $account, string $candidate): bool
    {
        $config = $this->services->config;
        $password = $config->adminPassword($account);
        if ($password === '' || strlen($config->adminSessionSecret) < 32) {
            return false;
        }
        $digest = static fn (string $value): string => hash_hmac('sha256', $value, $config->adminSessionSecret, true);

        return hash_equals($digest($password), $digest($candidate));
    }

    /**
     * Ce journal est un confort : sa panne ne doit laisser personne dehors.
     *
     * @param AdminSignIns::SIGNED_IN|AdminSignIns::SIGNED_OUT|AdminSignIns::FAILED $outcome
     */
    private function recordSignIn(ServerRequestInterface $request, AdminAccount $account, string $outcome): void
    {
        try {
            AdminSignIns::record($this->services->pdo(), $account, $outcome, $request->getHeaderLine('User-Agent'), $this->services->clock->now());
        } catch (Throwable $exception) {
            error_log('admin-sign-in.failed: ' . $exception::class);
        }
    }

    public function signOut(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $account = $this->services->sessions()->admin($request);
        if ($account !== null) {
            $this->recordSignIn($request, $account, AdminSignIns::SIGNED_OUT);
        }

        return $this->services->sessions()->withoutAdmin($response->withStatus(204));
    }

    /** Lu par la coquille de l'administration : la session est valable, et ce qui attend Arzu. */
    public function session(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $now = $this->services->clock->now();

        return Json::write($response, [
            'ok' => true,
            'account' => $this->services->sessions()->admin($request)?->value,
            'today' => LocalTime::localDateKey($now),
            'attention' => $this->attention($this->services->pdo(), $now),
        ]);
    }

    /** Une semaine de l'agenda, autour de `?date=` (aujourd'hui par défaut). */
    public function agenda(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $pdo = $this->services->pdo();
        $now = $this->services->clock->now();
        $today = LocalTime::localDateKey($now);
        $requested = $request->getQueryParams()['date'] ?? null;
        $anchor = is_string($requested) && LocalTime::isDateKey($requested) ? $requested : $today;
        $weekDays = LocalTime::localWeekDateKeys($anchor);
        $start = LocalTime::toDatabase(LocalTime::localDayBounds($weekDays[0])['start']);
        $end = LocalTime::toDatabase(LocalTime::localDayBounds($weekDays[count($weekDays) - 1])['end']);

        $appointments = Sql::rows(
            $pdo,
            "SELECT a.id, a.startsAt, a.endsAt,
                    a.serviceDurationMinutes, a.servicePriceCents, a.hasRealdeals, a.customerId, a.customerFirstName,
                    a.customerLastName, a.customerPhone, a.serviceNameSnapshot, a.source, a.status, a.visitId,
                    s.color AS serviceColor, c.name AS categoryName,
                    rp.packagePriceCents AS recognisedPackagePriceCents, sp.packageNameSnapshot AS packageName, " . self::MARKERS . "
             FROM appointment a
             JOIN service s ON s.id = a.serviceId
             LEFT JOIN customer cu ON cu.id = a.customerId
             LEFT JOIN service_category c ON c.id = s.categoryId
             LEFT JOIN customer_package rp ON rp.revenueAppointmentId = a.id
             LEFT JOIN package_session ps ON ps.appointmentId = a.id
             LEFT JOIN customer_package sp ON sp.id = ps.customerPackageId
             WHERE a.status IN ('CONFIRMED', 'COMPLETED', 'NO_SHOW') AND a.startsAt < ? AND a.endsAt > ?
             ORDER BY a.startsAt, a.id",
            [$end, $start],
        );
        $exceptions = Sql::rows($pdo, 'SELECT id, type, startsAt, endsAt, label FROM availability_exception WHERE startsAt < ? AND endsAt > ? ORDER BY startsAt', [$end, $start]);
        $weekly = Sql::rows($pdo, 'SELECT dayOfWeek, startMinute, endMinute FROM weekly_availability ORDER BY dayOfWeek, startMinute');

        return Json::write($response, [
            'ok' => true,
            'today' => $today,
            'anchor' => $anchor,
            'visibleDays' => AdminSettings::visibleDays($pdo),
            'attentionCount' => $this->attention($pdo, $now)['totalCount'],
            'appointments' => array_map(static fn (array $row): array => [
                'id' => Row::string($row, 'id'),
                'startsAt' => self::iso($row, 'startsAt'),
                'endsAt' => self::iso($row, 'endsAt'),
                'serviceDurationMinutes' => Row::int($row, 'serviceDurationMinutes'),
                'servicePriceCents' => Row::int($row, 'servicePriceCents'),
                'hasRealdeals' => Row::bool($row, 'hasRealdeals'),
                'recognisedPackagePriceCents' => $row['recognisedPackagePriceCents'] === null ? null : Row::int($row, 'recognisedPackagePriceCents'),
                'packageName' => Row::nullableString($row, 'packageName'),
                'customerId' => Row::nullableString($row, 'customerId'),
                'customerFirstName' => Row::nullableString($row, 'customerFirstName'),
                'customerLastName' => Row::string($row, 'customerLastName'),
                'customerPhone' => Row::nullableString($row, 'customerPhone'),
                'serviceNameSnapshot' => Row::string($row, 'serviceNameSnapshot'),
                'serviceColor' => Row::string($row, 'serviceColor'),
                'categoryName' => Row::nullableString($row, 'categoryName'),
                'source' => Row::string($row, 'source'),
                'status' => Row::string($row, 'status'),
                'visitId' => Row::nullableString($row, 'visitId'),
                'markers' => self::markers($row),
            ], $appointments),
            'exceptions' => array_map(static fn (array $row): array => [
                'id' => Row::string($row, 'id'),
                'type' => Row::string($row, 'type'),
                'startsAt' => self::iso($row, 'startsAt'),
                'endsAt' => self::iso($row, 'endsAt'),
                'label' => Row::nullableString($row, 'label'),
            ], $exceptions),
            'weekly' => array_map(static fn (array $row): array => [
                'dayOfWeek' => Row::int($row, 'dayOfWeek'),
                'startMinute' => Row::int($row, 'startMinute'),
                'endMinute' => Row::int($row, 'endMinute'),
            ], $weekly),
        ]);
    }

    /** Le bilan d'un mois ou d'une année ; le mois en cours par défaut. */
    public function report(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $now = $this->services->clock->now();
        $period = $request->getQueryParams()['period'] ?? null;
        $period = is_string($period) && AdminReport::isPeriod($period) ? $period : substr(LocalTime::localDateKey($now), 0, 7);

        return Json::write($response, ['ok' => true, ...AdminReport::build($this->services->pdo(), $period, $now)]);
    }

    /** @param array<string, string> $args */
    public function appointment(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $pdo = $this->services->pdo();
        $row = Sql::rows(
            $pdo,
            'SELECT a.id, a.serviceId, a.customerId, a.serviceNameSnapshot, a.servicePriceCents, a.startsAt, a.status,
                    a.customerFirstName, a.customerLastName, a.customerEmail, a.customerPhone, a.comment, a.hasRealdeals, a.visitId,
                    c.name AS categoryName, cp.id AS customerPackageId, cp.packageNameSnapshot, cp.packagePriceCents,
                    cp.installmentCount, cp.sessionCountSnapshot, cp.revenueAppointmentId,
                    cu.allergies, cu.preferences, cu.internalNote, ' . self::MARKERS . '
             FROM appointment a
             JOIN service s ON s.id = a.serviceId
             LEFT JOIN customer cu ON cu.id = a.customerId
             LEFT JOIN service_category c ON c.id = s.categoryId
             LEFT JOIN package_session ps ON ps.appointmentId = a.id
             LEFT JOIN customer_package cp ON cp.id = ps.customerPackageId
             WHERE a.id = ?',
            [$args['id'] ?? ''],
        )[0] ?? null;
        if ($row === null) {
            return Json::write($response, ['ok' => false, 'message' => self::NOT_FOUND], 404);
        }

        $customerPackageId = Row::nullableString($row, 'customerPackageId');
        $package = null;
        if ($customerPackageId !== null) {
            $package = [
                'id' => $customerPackageId,
                'name' => Row::string($row, 'packageNameSnapshot'),
                'priceCents' => Row::int($row, 'packagePriceCents'),
                'installmentCount' => Row::int($row, 'installmentCount'),
                'sessionCount' => Row::int($row, 'sessionCountSnapshot'),
                'usedSessions' => Sql::int($pdo, "SELECT COUNT(*) FROM package_session WHERE customerPackageId = ? AND creditState <> 'RETURNED'", [$customerPackageId]),
                'carriesRevenue' => Row::nullableString($row, 'revenueAppointmentId') === Row::string($row, 'id'),
            ];
        }

        return Json::write($response, [
            'ok' => true,
            'appointment' => [
                'id' => Row::string($row, 'id'),
                'serviceId' => Row::string($row, 'serviceId'),
                'customerId' => Row::nullableString($row, 'customerId'),
                'serviceNameSnapshot' => Row::string($row, 'serviceNameSnapshot'),
                'categoryName' => Row::nullableString($row, 'categoryName'),
                'servicePriceCents' => Row::int($row, 'servicePriceCents'),
                'startsAt' => self::iso($row, 'startsAt'),
                'status' => Row::string($row, 'status'),
                'customerFirstName' => Row::nullableString($row, 'customerFirstName'),
                'customerLastName' => Row::string($row, 'customerLastName'),
                'customerEmail' => Row::nullableString($row, 'customerEmail'),
                'customerPhone' => Row::nullableString($row, 'customerPhone'),
                'comment' => Row::nullableString($row, 'comment'),
                'hasRealdeals' => Row::bool($row, 'hasRealdeals'),
                'package' => $package,
                'customerNotes' => [
                    'allergies' => self::text($row, 'allergies'),
                    'preferences' => self::text($row, 'preferences'),
                    'internalNote' => self::text($row, 'internalNote'),
                ],
                'markers' => self::markers($row),
            ],
            'services' => Row::string($row, 'status') === 'CONFIRMED' ? ServiceOptions::forAppointment($pdo, Row::string($row, 'serviceId')) : [],
            'visit' => $this->otherServices($pdo, Row::nullableString($row, 'visitId'), Row::string($row, 'id')),
            'emailDeliveries' => AdminEmails::forAppointment($pdo, Row::string($row, 'id')),
        ]);
    }

    /**
     * @param array<string, mixed> $row
     * @return array{allergies: bool, comment: bool, consentForm: bool, firstVisit: bool, absences: int, notes: bool}
     */
    private static function markers(array $row): array
    {
        return [
            'allergies' => Row::bool($row, 'hasAllergies'),
            'comment' => Row::bool($row, 'hasComment'),
            'consentForm' => Row::bool($row, 'needsConsentForm'),
            'firstVisit' => Row::bool($row, 'isFirstVisit'),
            'absences' => Row::int($row, 'absences'),
            'notes' => Row::bool($row, 'hasNotes'),
        ];
    }

    /** @param array<string, mixed> $row */
    private static function text(array $row, string $column): ?string
    {
        $value = trim((string) Row::nullableString($row, $column));

        return $value === '' ? null : $value;
    }

    /**
     * Les autres soins de la même visite, annulés compris.
     *
     * @return list<array{id: string, serviceLabel: string, startsAt: string, status: string}>
     */
    private function otherServices(PDO $pdo, ?string $visitId, string $appointmentId): array
    {
        return array_map(static fn (array $row): array => [
            'id' => Row::string($row, 'id'),
            'serviceLabel' => French::serviceLabel(Row::string($row, 'serviceNameSnapshot'), Row::nullableString($row, 'categoryName')),
            'startsAt' => self::iso($row, 'startsAt'),
            'status' => Row::string($row, 'status'),
        ], $visitId === null ? [] : Sql::rows(
            $pdo,
            'SELECT a.id, a.serviceNameSnapshot, a.startsAt, a.status, c.name AS categoryName FROM appointment a
               JOIN service s ON s.id = a.serviceId
               LEFT JOIN service_category c ON c.id = s.categoryId
              WHERE a.visitId = ? AND a.id <> ? ORDER BY a.startsAt, a.id',
            [$visitId, $appointmentId],
        ));
    }

    /** @param array<string, string> $args */
    public function changeStatus(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        try {
            $input = Input::from($request);
            $target = $input->string('targetStatus', 16);
        } catch (InvalidInput) {
            $target = '';
        }
        if (!in_array($target, [AppointmentStatus::CONFIRMED, AppointmentStatus::NO_SHOW], true)) {
            return Json::write($response, ['ok' => false, 'message' => self::STATUS_INVALID], 400);
        }

        try {
            $appointment = AppointmentStatus::change($this->services->pdo(), $args['id'] ?? '', $target, $input->value('scope') === 'visit');
        } catch (AdminException $exception) {
            return Json::write($response, ['ok' => false, 'message' => match ($exception->reason) {
                AdminException::OVERLAP => self::STATUS_OVERLAP,
                AdminException::PACKAGE_UNAVAILABLE => self::STATUS_PACKAGE,
                default => self::STATUS_STALE,
            }], 409);
        }

        return Json::write($response, [
            'ok' => true,
            'message' => $appointment['status'] === AppointmentStatus::NO_SHOW
                ? 'Le rendez-vous est marqué comme absence.'
                : 'Le rendez-vous est de nouveau confirmé.',
        ]);
    }

    /** @param array<string, string> $args */
    public function setRealdeals(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        try {
            AppointmentStatus::setRealdeals($this->services->pdo(), $args['id'] ?? '', Input::from($request)->bool('realdeals'));
        } catch (InvalidInput) {
            return Json::write($response, ['ok' => false, 'message' => self::STATUS_INVALID], 400);
        } catch (AdminException) {
            return Json::write($response, ['ok' => false, 'message' => self::NOT_FOUND], 404);
        }

        return Json::write($response, ['ok' => true]);
    }

    /** @param array<string, string> $args */
    public function setPrice(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        try {
            $priceCents = Input::from($request)->int('priceCents');
        } catch (InvalidInput) {
            $priceCents = -1;
        }
        if ($priceCents < 0 || $priceCents > self::MAX_PRICE_CENTS) {
            return Json::write($response, ['ok' => false, 'message' => 'Ce prix n’est pas valable. Écrivez un montant en francs, par exemple 80 ou 75.50.'], 400);
        }
        try {
            AppointmentStatus::setPrice($this->services->pdo(), $args['id'] ?? '', $priceCents);
        } catch (AdminException $exception) {
            return $exception->reason === AdminException::PACKAGE_UNAVAILABLE
                ? Json::write($response, ['ok' => false, 'message' => 'Ce soin est compris dans un forfait : il n’a pas de prix à lui.'], 409)
                : Json::write($response, ['ok' => false, 'message' => self::NOT_FOUND], 404);
        }

        return Json::write($response, ['ok' => true, 'message' => 'Le prix est maintenant de ' . French::price($priceCents) . '. Aucun e-mail ne part.']);
    }

    /** @return array{pendingRequestCount: int, conflictGroupCount: int, conflictAppointmentCount: int, packageCreditCount: int, totalCount: int} */
    private function attention(PDO $pdo, DateTimeImmutable $now): array
    {
        $pendingRequestCount = (new LateRequests($pdo))->pendingCount($now);
        $upcoming = Conflicts::upcoming($pdo, $now);
        $conflictGroupCount = count($upcoming['groups']);
        $conflictAppointmentCount = count(array_unique(array_merge(...array_map(static fn (array $c): array => [$c['firstId'], $c['secondId']], $upcoming['conflicts']))));
        $packageCreditCount = Sql::int($pdo, "SELECT COUNT(*) FROM package_session WHERE creditState = 'DECISION_REQUIRED'");

        return [
            'pendingRequestCount' => $pendingRequestCount,
            'conflictGroupCount' => $conflictGroupCount,
            'conflictAppointmentCount' => $conflictAppointmentCount,
            'packageCreditCount' => $packageCreditCount,
            'totalCount' => $pendingRequestCount + $conflictGroupCount + $packageCreditCount,
        ];
    }

    /** @param array<string, mixed> $row */
    private static function iso(array $row, string $column): string
    {
        return LocalTime::toIso(LocalTime::fromDatabase(Row::string($row, $column)));
    }
}
