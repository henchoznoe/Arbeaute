<?php

declare(strict_types=1);

namespace Arbeaute\Http\Controller;

use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Http\ClientIp;
use Arbeaute\Http\Input;
use Arbeaute\Http\InvalidInput;
use Arbeaute\Http\Json;
use Arbeaute\Http\Messages;
use Arbeaute\Http\Services;
use Arbeaute\Packages\CustomerPackages;
use Arbeaute\Packages\PackagePurchaseException;
use Arbeaute\Packages\PackagePurchases;
use Arbeaute\Packages\PackageRules;
use Arbeaute\Reservation\Appointment;
use Arbeaute\Reservation\Appointments;
use Arbeaute\Reservation\Availability\Availability;
use Arbeaute\Reservation\Availability\PdoWindowLoader;
use Arbeaute\Reservation\Availability\WindowRequest;
use Arbeaute\Reservation\BookingSettings;
use Arbeaute\Reservation\Calendar;
use Arbeaute\Reservation\Customer;
use Arbeaute\Reservation\CustomerData;
use Arbeaute\Reservation\Customers;
use Arbeaute\Reservation\Identity;
use Arbeaute\Reservation\LateRequestException;
use Arbeaute\Reservation\LateRequests;
use Arbeaute\Reservation\LocalTime;
use Arbeaute\Reservation\Realdeals;
use Arbeaute\Reservation\ReservationException;
use Arbeaute\Reservation\Visit;
use Arbeaute\Support\French;
use DateTimeImmutable;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/**
 * « Mes rendez-vous » : s'ouvre avec un code reçu par e-mail, ou par le lien
 * personnel d'un message. L'appareil reste reconnu trente jours. Réserver
 * n'ouvre jamais l'espace : l'adresse saisie peut être celle d'une autre.
 */
final readonly class CustomerController
{
    public const string MANAGE_PATH = '/mes-rendez-vous';
    public const int HISTORY_LIMIT = 8;
    private const int MUTATION_LIMIT = 10;
    private const int QUARTER_HOUR = 15 * 60 * 1000;
    private const int HOUR = 3_600_000;
    private const int DAY = 24 * self::HOUR;
    /** Par jour. */
    private const int CODES_PER_PERSON = 10;
    /** Par jour ; plus large, car un Wi-Fi ou un opérateur mobile partage son adresse. */
    private const int CODES_PER_DEVICE = 30;

    public function __construct(private Services $services)
    {
    }

    /**
     * Envoie un code. Une adresse inconnue est dite telle quelle : la
     * reconnaissance d'adresse de la réservation le révèle déjà, et la
     * personne corrige sa faute de frappe.
     */
    public function sendCode(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $now = $this->services->clock->now();
        $limiter = $this->services->rateLimiter();
        try {
            $input = Input::from($request);
            $input->honeypot();
            $email = $input->string('email', 254);
            if (!$limiter->check('login-code-ip', ClientIp::of($request), 10, self::QUARTER_HOUR, $now)->allowed) {
                return Json::write($response, ['ok' => false, 'reason' => 'TOO_MANY', 'message' => Messages::TOO_MANY_ATTEMPTS], 429);
            }
            $customer = $this->byEmail($email);
        } catch (InvalidInput | InvalidArgumentException) {
            $customer = null;
        }
        if ($customer === null) {
            return Json::write($response, ['ok' => false, 'reason' => 'UNKNOWN_EMAIL', 'message' => Messages::UNKNOWN_EMAIL], 401);
        }
        $refusal = $this->codeRefusal($request, $customer['id'], $now);
        if ($refusal !== null) {
            return Json::write($response, ...$refusal);
        }

        $code = $this->services->loginCodes()->issue($customer['id'], $now);
        $sent = $this->notifySafely(fn (): ?string => $this->services->notifier->loginCode($customer['id'], $customer['email'], $customer['greeting'], $code));

        return $sent === null
            ? Json::write($response, ['ok' => false, 'reason' => 'UNAVAILABLE', 'message' => Messages::CODE_UNAVAILABLE], 503)
            : Json::write($response, ['ok' => true]);
    }

    public function signIn(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $now = $this->services->clock->now();
        $customer = null;
        $outcome = 'CODE_WRONG';
        try {
            $input = Input::from($request);
            $code = (string) preg_replace('/\D/', '', $input->string('code', 20));
            if (!$this->services->rateLimiter()->check('customer-identification', ClientIp::of($request), 10, self::QUARTER_HOUR, $now)->allowed) {
                return Json::write($response, ['ok' => false, 'reason' => 'TOO_MANY', 'message' => Messages::TOO_MANY_ATTEMPTS], 429);
            }
            $customer = $this->byEmail($input->string('email', 254));
            if ($customer !== null) {
                $outcome = $this->services->loginCodes()->redeem($customer['id'], $code, $now);
            }
        } catch (InvalidInput | InvalidArgumentException) {
            $customer = null;
        }
        if ($customer === null || $outcome !== 'OK') {
            return Json::write($response, ['ok' => false, 'reason' => $outcome, 'message' => $outcome === 'CODE_EXPIRED' ? Messages::CODE_EXPIRED : Messages::CODE_WRONG], 401);
        }

        return $this->services->sessions()->withCustomer(Json::write($response, ['ok' => true]), $customer['id'], $customer['identityVersion']);
    }

    public function signOut(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return $this->services->sessions()->withoutCustomer($response->withStatus(204));
    }

    /**
     * Le lien « Déplacer ou annuler » des e-mails : son jeton signé prouve que la
     * personne lit cette boîte. La session s'ouvre puis la page redirige sans
     * lui, pour qu'il ne reste ni dans l'historique ni dans le `Referer`. Pas de
     * contrôle d'origine : un client de messagerie n'en envoie pas. Les anciens
     * liens, qui ne portaient que l'adresse, mènent à la demande de code.
     */
    public function signInFromLink(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $token = $request->getQueryParams()['jeton'] ?? null;
        $link = is_string($token) ? $this->services->sessions()->customerFromLink($token) : null;
        $customer = $link === null ? null : Customers::findForSession($this->services->pdo(), $link['subject'], $link['version']);

        $response = $response->withHeader('Cache-Control', 'no-store')->withHeader('Referrer-Policy', 'no-referrer');
        if ($customer === null) {
            return $response->withStatus(302)->withHeader('Location', self::MANAGE_PATH . '?error=lien');
        }

        return $this->services->sessions()->withCustomer($response->withStatus(302)->withHeader('Location', self::MANAGE_PATH), $customer->id, $customer->identityVersion);
    }

    /** Tout ce qu'affiche « Mes rendez-vous », en une requête. */
    public function dashboard(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $customer = $this->sessionCustomer($request);
        if ($customer === null) {
            return Json::write($response, ['ok' => false, 'message' => Messages::CUSTOMER_SESSION_EXPIRED], 401);
        }
        $pdo = $this->services->pdo();
        $now = $this->services->clock->now();
        $settings = BookingSettings::load($pdo);
        $limits = LocalTime::bookingDateLimits($now, $settings->bookingHorizonMonths);
        $nowDb = LocalTime::toDatabase($now);

        $upcoming = $this->appointmentsFor($customer->id, "a.status = 'CONFIRMED' AND a.startsAt > ?", [$nowDb], 'ASC', null);
        $history = $this->appointmentsFor($customer->id, "(a.status <> 'CONFIRMED' OR a.startsAt <= ?)", [$nowDb], 'DESC', self::HISTORY_LIMIT);

        return Json::write($response, [
            'ok' => true,
            'customer' => [
                'firstName' => $customer->firstName,
                'lastName' => $customer->lastName,
                'email' => $customer->email,
                'phone' => Identity::formatPhoneForDisplay($customer->phone),
                'remindersEnabled' => $customer->remindersEnabled,
            ],
            'booking' => ['min' => $limits['min'], 'max' => $limits['max'], 'customerChangeCutoffLabel' => LocalTime::CUSTOMER_CHANGE_CUTOFF_HOURS . ' heures'],
            'packages' => $this->packagesFor($customer->id, $now),
            'pendingRequests' => array_map(static fn ($lateRequest): array => [
                'id' => $lateRequest->id,
                'serviceLabel' => French::serviceLabel($lateRequest->serviceName, $lateRequest->categoryName),
                'dateLabel' => French::appointmentDate($lateRequest->requestedStartsAt),
                'requestedStartsAt' => LocalTime::toIso($lateRequest->requestedStartsAt),
                'answerByLabel' => LocalTime::formatSlotTime($lateRequest->answerBy()),
                'priceLabel' => $lateRequest->hasRealdeals ? Realdeals::INSTRUCTION : French::price($lateRequest->priceCents),
                'comment' => $lateRequest->comment,
            ], (new LateRequests($pdo))->pendingForCustomer($customer->id, $now)),
            'upcoming' => array_map(fn (array $row): array => $this->appointmentView($row, $now, withCalendar: true), $upcoming),
            'history' => array_map(fn (array $row): array => $this->appointmentView($row, $now, withCalendar: false), $history),
        ]);
    }

    /** Téléphone et rappels ; l'adresse demande un code. */
    public function saveProfile(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        try {
            $input = Input::from($request);
            $changes = ['phone' => Identity::normalizePhone($input->string('phone', 64)), 'remindersEnabled' => $input->bool('remindersEnabled')];
        } catch (InvalidInput | InvalidArgumentException) {
            return Json::write($response, ['ok' => false, 'message' => Messages::PHONE_INVALID], 422);
        }
        $customer = $this->mutatingCustomer($request, $response);
        if ($customer instanceof ResponseInterface) {
            return $customer;
        }

        return $this->profileSaved($response, Customers::updateOwn($this->services->pdo(), $customer, $changes, $this->services->clock->now()), 'Vos coordonnées sont enregistrées.');
    }

    /** Envoie un code à la nouvelle adresse : rien ne change avant qu'il soit recopié. */
    public function requestNewEmail(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        try {
            $email = Identity::normalizeEmail(Input::from($request)->string('email', 254));
        } catch (InvalidInput | InvalidArgumentException) {
            return Json::write($response, ['ok' => false, 'message' => Messages::EMAIL_INVALID], 422);
        }
        $customer = $this->mutatingCustomer($request, $response);
        if ($customer instanceof ResponseInterface) {
            return $customer;
        }
        if ($email === $customer->email) {
            return Json::write($response, ['ok' => false, 'message' => Messages::EMAIL_SAME], 422);
        }
        if (Sql::int($this->services->pdo(), 'SELECT COUNT(*) FROM customer WHERE emailNormalized = ?', [$email]) > 0) {
            return Json::write($response, ['ok' => false, 'message' => Messages::EMAIL_TAKEN], 409);
        }
        $now = $this->services->clock->now();
        $refusal = $this->codeRefusal($request, $customer->id, $now);
        if ($refusal !== null) {
            return Json::write($response, ...$refusal);
        }
        $code = $this->services->loginCodes()->issue($customer->id, $now, $email);
        $sent = $this->notifySafely(fn (): ?string => $this->services->notifier->newEmailCode($customer->id, $email, $customer->firstName ?? $customer->lastName, $code));

        return $sent === null
            ? Json::write($response, ['ok' => false, 'message' => Messages::CODE_UNAVAILABLE], 503)
            : Json::write($response, ['ok' => true, 'message' => '']);
    }

    public function confirmNewEmail(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        try {
            $input = Input::from($request);
            $email = Identity::normalizeEmail($input->string('email', 254));
            $code = (string) preg_replace('/\D/', '', $input->string('code', 20));
        } catch (InvalidInput | InvalidArgumentException) {
            return Json::write($response, ['ok' => false, 'message' => Messages::CODE_WRONG], 422);
        }
        $customer = $this->mutatingCustomer($request, $response);
        if ($customer instanceof ResponseInterface) {
            return $customer;
        }
        $now = $this->services->clock->now();
        $outcome = $this->services->loginCodes()->redeem($customer->id, $code, $now, $email);
        if ($outcome !== 'OK') {
            return Json::write($response, ['ok' => false, 'message' => $outcome === 'CODE_EXPIRED' ? Messages::CODE_EXPIRED : Messages::CODE_WRONG], 409);
        }
        $updated = Customers::updateOwn($this->services->pdo(), $customer, ['email' => $email], $now);
        if ($updated !== null) {
            $this->notifySafely(fn (): ?string => $this->services->notifier->emailChanged($customer->id, $customer->email, $customer->firstName ?? $customer->lastName));
        }

        return $this->profileSaved($response, $updated, 'Votre adresse e-mail est changée.');
    }

    /** Ouvert par un lien : sans session, la page redemande un code. */
    public function downloadData(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $customer = $this->sessionCustomer($request);
        if ($customer === null) {
            return $response->withStatus(303)->withHeader('Location', self::MANAGE_PATH)->withHeader('Cache-Control', 'no-store');
        }
        $now = $this->services->clock->now();
        // L'indicateur UTF-8 évite les accents illisibles dans le Bloc-notes.
        $response->getBody()->write("\u{FEFF}" . CustomerData::text($this->services->pdo(), $customer, $now));

        return $response
            ->withHeader('Content-Type', 'text/plain; charset=utf-8')
            ->withHeader('Content-Disposition', 'attachment; filename="arbeaute-mes-donnees-' . LocalTime::localDateKey($now) . '.txt"')
            ->withHeader('Cache-Control', 'private, no-store, max-age=0');
    }

    /** Changer d'adresse ou de numéro ferme les sessions ouvertes : celle-ci est renouvelée. */
    private function profileSaved(ResponseInterface $response, ?Customer $customer, string $message): ResponseInterface
    {
        return $customer === null
            ? Json::write($response, ['ok' => false, 'message' => Messages::EMAIL_TAKEN], 409)
            : $this->services->sessions()->withCustomer(Json::write($response, ['ok' => true, 'message' => $message]), $customer->id, $customer->identityVersion);
    }

    /**
     * Par personne et par appareil d'abord : une seule adresse, ou un seul
     * appareil, ne doit pas épuiser les envois de tout le monde. Le plafond
     * commun garde un cinquième de la limite du SMTP pour les confirmations et
     * les rappels ; l'atteindre n'est la faute de personne, le message le dit.
     *
     * @return ?array{array{ok: false, reason: string, message: string}, int} le refus et son code HTTP
     */
    private function codeRefusal(ServerRequestInterface $request, string $customerId, DateTimeImmutable $now): ?array
    {
        $limiter = $this->services->rateLimiter();
        // L'appareil en premier : une fois bloqué, il n'entame plus le compte des autres.
        if (!$limiter->check('login-code-ip-day', ClientIp::of($request), self::CODES_PER_DEVICE, self::DAY, $now)->allowed
            || !$limiter->check('login-code-email', $customerId, 5, self::HOUR, $now)->allowed
            || !$limiter->check('login-code-email-day', $customerId, self::CODES_PER_PERSON, self::DAY, $now)->allowed) {
            return [['ok' => false, 'reason' => 'TOO_MANY', 'message' => Messages::TOO_MANY_ATTEMPTS], 429];
        }

        return $limiter->check('login-code-day', 'all', intdiv($this->services->config->mailDailyLimit * 4, 5), self::DAY, $now)->allowed
            ? null
            : [['ok' => false, 'reason' => 'UNAVAILABLE', 'message' => Messages::CODE_UNAVAILABLE], 503];
    }

    public function bookablePackages(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $customer = $this->sessionCustomer($request);
        if ($customer === null) {
            return Json::write($response, ['ok' => false, 'message' => Messages::PACKAGE_SESSION_EXPIRED], 401);
        }

        return Json::write($response, [
            'ok' => true,
            'customer' => ['name' => $customer->firstName ?? $customer->lastName, 'email' => $customer->email],
            'packages' => CustomerPackages::bookable($this->services->pdo(), $customer->id, $this->services->clock->now()),
        ]);
    }

    /**
     * Le calendrier de déplacement ne montre que le réservable : déplacer un
     * rendez-vous acquis n'ouvre pas droit aux heures sur demande.
     *
     * @param array{id: string} $args
     */
    public function moveAvailability(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $from = $request->getQueryParams()['from'] ?? null;
        if (!is_string($from) || !LocalTime::isDateKey($from)) {
            return Json::write($response, ['days' => (object) []]);
        }
        $start = LocalTime::addLocalDays($from, -PublicController::WEEK);
        $window = $this->moveRequest($request, $response, $args['id'], $start, LocalTime::addLocalDays($start, PublicController::WINDOW - 1));
        if ($window instanceof ResponseInterface) {
            return $window;
        }
        $days = (new Availability(new PdoWindowLoader($this->services->pdo())))->availabilityByDate(
            $window,
            $this->services->clock->now(),
            BookingSettings::load($this->services->pdo())->withoutLateRequests(),
        );

        return Json::write($response, ['days' => (object) $days]);
    }

    /** @param array{id: string} $args */
    public function moveNextSlot(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $from = $request->getQueryParams()['from'] ?? null;
        if (!is_string($from) || !LocalTime::isDateKey($from)) {
            return Json::write($response, ['next' => null]);
        }
        $window = $this->moveRequest($request, $response, $args['id'], $from, $from);
        if ($window instanceof ResponseInterface) {
            return $window;
        }
        $next = (new Availability(new PdoWindowLoader($this->services->pdo())))->nextAvailable($window, $this->services->clock->now(), BookingSettings::load($this->services->pdo()));

        return Json::write($response, ['next' => PublicController::nextPayload($next)]);
    }

    /** @param array{id: string} $args */
    public function move(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        try {
            $startsAt = Input::from($request)->instant('startsAt');
        } catch (InvalidInput) {
            return Json::write($response, ['ok' => false, 'message' => Messages::MOVE_INVALID], 422);
        }
        $customer = $this->mutatingCustomer($request, $response);
        if ($customer instanceof ResponseInterface) {
            return $customer;
        }

        $now = $this->services->clock->now();
        try {
            $moved = (new Appointments($this->services->pdo()))->move($args['id'], $customer->id, $startsAt, $now);
        } catch (ReservationException $exception) {
            return Json::write($response, ['ok' => false, 'message' => match ($exception->reason) {
                'SLOT_UNAVAILABLE' => Messages::MOVE_TAKEN,
                'PACKAGE_EXPIRED' => Messages::MOVE_PACKAGE_EXPIRED,
                default => Messages::MOVE_UNAVAILABLE,
            }], 409);
        }

        return Json::write($response, [
            'ok' => true,
            'message' => 'Votre rendez-vous a bien été déplacé.',
            'notifiedEmail' => $this->notifySafely(fn (): ?string => count($moved) === 1 ? $this->services->notifier->appointmentRescheduled($moved[0]) : $this->services->notifier->visitRescheduled($moved)),
            'calendar' => Calendar::visits([$moved], $now),
        ]);
    }

    /**
     * Un seul soin, sauf `scope: visit` : un ancien onglet n'annule jamais plus
     * que ce qu'il montre.
     *
     * @param array{id: string} $args
     */
    public function cancel(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $customer = $this->mutatingCustomer($request, $response);
        if ($customer instanceof ResponseInterface) {
            return $customer;
        }
        try {
            ['cancelled' => $cancelled, 'kept' => $kept] = (new Appointments($this->services->pdo()))
                ->cancel($args['id'], $customer->id, $this->services->clock->now(), Input::from($request)->value('scope') === 'visit');
        } catch (ReservationException) {
            return Json::write($response, ['ok' => false, 'message' => Messages::CANCEL_UNAVAILABLE], 409);
        }

        return Json::write($response, [
            'ok' => true,
            'message' => $kept === [] ? 'Votre rendez-vous a bien été annulé.' : Messages::SERVICE_CANCELLED,
            'notifiedEmail' => $this->notifySafely(fn (): ?string => count($cancelled) === 1 && $kept === []
                ? $this->services->notifier->appointmentCancelled($cancelled[0])
                : $this->services->notifier->visitCancelled($cancelled, $kept)),
        ]);
    }

    /** @param array{id: string} $args */
    public function withdrawRequest(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $customer = $this->sessionCustomer($request);
        if ($customer === null) {
            return Json::write($response, ['ok' => false, 'message' => Messages::CUSTOMER_SESSION_EXPIRED], 401);
        }
        try {
            (new LateRequests($this->services->pdo()))->withdraw($args['id'], $customer->id, $this->services->clock->now());
        } catch (LateRequestException) {
            return Json::write($response, ['ok' => false, 'message' => Messages::WITHDRAW_UNAVAILABLE], 409);
        }

        return Json::write($response, ['ok' => true, 'message' => 'Votre demande a été retirée.']);
    }

    public function bookPackageSession(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $failure = ['ok' => false, 'reason' => 'UNKNOWN', 'message' => Messages::PACKAGE_FAILED];
        $input = Input::from($request);
        try {
            $packageId = $input->string('customerPackageId', 191);
            $serviceId = $input->string('serviceId', 191);
            $startsAt = $input->instant('startsAt');
            $comment = $input->optionalString('comment', 1000);
            $input->consent();
            $input->honeypot();
        } catch (InvalidInput) {
            return Json::write($response, $failure, 422);
        }

        $customer = $this->sessionCustomer($request);
        if ($customer === null) {
            return Json::write($response, ['ok' => false, 'reason' => 'INVALID_CUSTOMER', 'message' => Messages::PACKAGE_SESSION_EXPIRED], 401);
        }
        $now = $this->services->clock->now();
        $limiter = $this->services->rateLimiter();
        if (!$limiter->check('customer-mutation', $customer->id, 20, self::HOUR, $now)->allowed
            || !$limiter->check('public-package-session-ip', ClientIp::of($request), 20, self::HOUR, $now)->allowed) {
            return Json::write($response, ['ok' => false, 'reason' => 'TOO_MANY', 'message' => Messages::TOO_MANY_ATTEMPTS], 429);
        }

        try {
            $result = (new PackagePurchases($this->services->pdo()))->bookSession([
                'customerPackageId' => $packageId, 'customerId' => $customer->id, 'serviceId' => $serviceId, 'startsAt' => $startsAt, 'comment' => $comment,
            ], $now);
        } catch (PackagePurchaseException) {
            return Json::write($response, ['ok' => false, 'reason' => 'SLOT_CONFLICT', 'message' => Messages::PACKAGE_SESSION_TAKEN], 409);
        }

        $sold = (new BookingController($this->services))->soldPackage($packageId);
        $used = Sql::int($this->services->pdo(), "SELECT COUNT(*) FROM package_session WHERE customerPackageId = ? AND creditState <> 'RETURNED'", [$packageId]);
        $appointment = $result['appointment'];
        $notified = $this->notifySafely(fn (): ?string => $this->services->notifier->appointmentConfirmed($appointment, [...$sold, 'isInitialAppointment' => false]));

        return Json::write($response, [
            'ok' => true,
            'message' => 'Votre séance est confirmée et déduite de votre forfait.',
            'appointment' => BookingController::packageAppointment($appointment, $sold, 'Inclus dans le forfait', $sold['sessionCount'] - $used, $notified, $now),
        ], 201);
    }

    /** @return array{id: string, identityVersion: int, email: string, greeting: string}|null */
    private function byEmail(string $value): ?array
    {
        $row = Sql::rows($this->services->pdo(), 'SELECT id, identityVersion, email, COALESCE(firstName, lastName) AS greeting FROM customer WHERE emailNormalized = ? AND anonymizedAt IS NULL', [Identity::normalizeEmail($value)])[0] ?? null;

        return $row === null ? null : ['id' => Row::string($row, 'id'), 'identityVersion' => Row::int($row, 'identityVersion'), 'email' => Row::string($row, 'email'), 'greeting' => Row::string($row, 'greeting')];
    }

    private function sessionCustomer(ServerRequestInterface $request): ?Customer
    {
        $session = $this->services->sessions()->customer($request);

        return $session === null ? null : Customers::findForSession($this->services->pdo(), $session['subject'], $session['version']);
    }

    /** Une session valide, et pas plus de dix modifications par heure ; sinon, le refus à renvoyer. */
    private function mutatingCustomer(ServerRequestInterface $request, ResponseInterface $response): Customer|ResponseInterface
    {
        $customer = $this->sessionCustomer($request);
        if ($customer === null) {
            return Json::write($response, ['ok' => false, 'message' => Messages::CUSTOMER_SESSION_EXPIRED], 401);
        }

        return $this->services->rateLimiter()->check('customer-mutation', $customer->id, self::MUTATION_LIMIT, self::HOUR, $this->services->clock->now())->allowed
            ? $customer
            : Json::write($response, ['ok' => false, 'reason' => 'TOO_MANY', 'message' => Messages::CHANGES_TOO_MANY], 429);
    }

    /**
     * Les heures où déplacer la visite de ce rendez-vous ; sinon, le refus à
     * renvoyer : un calendrier vide ferait croire que rien n'est libre.
     */
    private function moveRequest(ServerRequestInterface $request, ResponseInterface $response, string $appointmentId, string $from, string $to): WindowRequest|ResponseInterface
    {
        $customer = $this->sessionCustomer($request);
        if ($customer === null) {
            return Json::write($response, ['ok' => false, 'message' => Messages::CUSTOMER_SESSION_EXPIRED], 401);
        }
        $pdo = $this->services->pdo();
        $members = Appointments::changeable($pdo, $appointmentId, $customer->id, $this->services->clock->now());

        return ($members === [] ? null : Visit::moveRequest($pdo, $members, $from, $to))
            ?? Json::write($response, ['ok' => false, 'message' => Messages::MOVE_UNAVAILABLE], 409);
    }

    /**
     * @param list<scalar|null> $parameters
     * @return list<array<string, mixed>>
     */
    private function appointmentsFor(string $customerId, string $condition, array $parameters, string $order, ?int $limit): array
    {
        return Sql::rows(
            $this->services->pdo(),
            "SELECT a.*, c.name AS categoryName, s.slug AS serviceSlug, s.isBookable AS serviceIsBookable, s.isVisible AS serviceIsVisible, s.isArchived AS serviceIsArchived,
                    ps.customerPackageId, cp.packageNameSnapshot, cp.packagePriceCents, cp.installmentCount, cp.revenueAppointmentId
               FROM appointment a
               JOIN service s ON s.id = a.serviceId
               LEFT JOIN service_category c ON c.id = s.categoryId
               LEFT JOIN package_session ps ON ps.appointmentId = a.id
               LEFT JOIN customer_package cp ON cp.id = ps.customerPackageId
              WHERE a.customerId = ? AND {$condition}
              ORDER BY a.startsAt {$order}" . ($limit === null ? '' : " LIMIT {$limit}"),
            [$customerId, ...$parameters],
        );
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function appointmentView(array $row, DateTimeImmutable $now, bool $withCalendar): array
    {
        $appointment = Appointment::fromRow($row);
        // Délai et agenda valent pour toute la visite ; un soin annulé n'en fait plus partie.
        $members = $appointment->status === 'CONFIRMED' ? Visit::ownMembers($this->services->pdo(), $appointment) : [];
        $members = $members === [] ? [$appointment] : $members;
        // Des heures qui ne suivent plus l'enchaînement prévu : « Déplacer » les
        // resserre.
        $canTighten = array_map(static fn (Appointment $member): int => intdiv($member->startsAt->getTimestamp() - $members[0]->startsAt->getTimestamp(), 60), $members)
            !== Visit::offsets(array_map(static fn (Appointment $member) => $member->timingsFromSnapshot(), $members));
        $packageId = Row::nullableString($row, 'customerPackageId');
        $packageName = Row::nullableString($row, 'packageNameSnapshot');
        $label = French::serviceLabel($appointment->serviceName, $appointment->categoryName);

        if ($packageId !== null && $packageName !== null) {
            $priceLabel = Row::nullableString($row, 'revenueAppointmentId') === $appointment->id
                ? 'Prix total du forfait : ' . French::price(Row::int($row, 'packagePriceCents')) . ' · ' . mb_strtolower(PackageRules::formatInstallmentChoice(Row::int($row, 'installmentCount'))) . ' sur place'
                : "Séance incluse dans {$packageName}";
            $bookingPath = '/reservation?' . http_build_query(['type' => 'mon-forfait', 'utiliserForfait' => $packageId, 'serviceId' => $appointment->serviceId], '', '&', PHP_QUERY_RFC3986);
        } else {
            $priceLabel = BookingController::priceLabel($appointment);
            $rebookable = Row::bool($row, 'serviceIsBookable') && Row::bool($row, 'serviceIsVisible') && !Row::bool($row, 'serviceIsArchived');
            $bookingPath = $rebookable ? '/reservation?service=' . rawurlencode(Row::string($row, 'serviceSlug')) : null;
        }

        $state = match (true) {
            $appointment->status === 'CANCELLED' => 'CANCELLED',
            $appointment->status === 'COMPLETED' => 'COMPLETED',
            $appointment->status === 'NO_SHOW' => 'NO_SHOW',
            $appointment->startsAt > $now => 'UPCOMING',
            $appointment->endsAt > $now => 'IN_PROGRESS',
            default => 'PAST',
        };

        return [
            'id' => $appointment->id,
            'visitId' => $appointment->visitId,
            'serviceId' => $appointment->serviceId,
            'serviceLabel' => $label,
            'dateLabel' => French::appointmentDate($appointment->startsAt),
            'dateKey' => LocalTime::localDateKey($appointment->startsAt),
            'startsAt' => LocalTime::toIso($appointment->startsAt),
            'endsAt' => LocalTime::toIso($appointment->endsAt),
            'canTighten' => $canTighten,
            'priceLabel' => $priceLabel,
            'state' => $state,
            'stateLabel' => ['UPCOMING' => 'Rendez-vous confirmé', 'IN_PROGRESS' => 'En cours', 'PAST' => 'Rendez-vous passé', 'CANCELLED' => 'Annulé', 'COMPLETED' => 'Terminé', 'NO_SHOW' => 'Absence'][$state],
            'canChange' => $appointment->status === 'CONFIRMED' && $now < $members[0]->customerChangeDeadline(),
            'changeDeadlineLabel' => French::appointmentDate($members[0]->customerChangeDeadline()),
            'bookingPath' => $bookingPath,
            'calendar' => match (true) {
                !$withCalendar => null,
                count($members) > 1 => Calendar::visits([$members], $now),
                default => Calendar::appointment($appointment->visitId ?? $appointment->id, implode(' — ', array_filter([$packageName, $label])), $appointment->startsAt, $appointment->endsAt, $now),
            },
        ];
    }

    /** @return list<array<string, mixed>> */
    private function packagesFor(string $customerId, DateTimeImmutable $now): array
    {
        $pdo = $this->services->pdo();
        $result = [];
        foreach (Sql::rows($pdo, "SELECT * FROM customer_package WHERE customerId = ? AND status = 'ACTIVE' ORDER BY createdAt DESC", [$customerId]) as $row) {
            $states = array_map(static fn (array $session): string => Row::string($session, 'creditState'), Sql::rows($pdo, 'SELECT creditState FROM package_session WHERE customerPackageId = ?', [Row::string($row, 'id')]));
            $credits = PackageRules::creditSummary(Row::int($row, 'sessionCountSnapshot'), $states);
            $startsAt = Row::nullableString($row, 'validityStartsAt');
            $override = Row::nullableString($row, 'expiresAtOverride');
            $expiry = PackageRules::expiry($startsAt === null ? null : LocalTime::fromDatabase($startsAt), Row::int($row, 'validityMonthsSnapshot'), $override === null ? null : LocalTime::fromDatabase($override));
            $result[] = [
                'id' => Row::string($row, 'id'),
                'name' => Row::string($row, 'packageNameSnapshot'),
                'sessionCount' => Row::int($row, 'sessionCountSnapshot'),
                'remainingCredits' => $credits['remaining'],
                'pendingDecisions' => $credits['decisions'],
                'priceLabel' => 'Prix total du forfait : ' . French::price(Row::int($row, 'packagePriceCents')),
                'installmentLabel' => PackageRules::formatInstallmentChoice(Row::int($row, 'installmentCount')) . ' sur place',
                'expiresAt' => $expiry === null ? null : LocalTime::toIso($expiry),
                'validityLabel' => $expiry === null ? 'La validité commencera au premier rendez-vous.' : 'Valable jusqu’au ' . French::longDate($expiry),
                'canBook' => $credits['remaining'] > 0 && ($expiry === null || $expiry >= $now),
                'bookingPath' => '/reservation?type=mon-forfait&utiliserForfait=' . rawurlencode(Row::string($row, 'id')),
            ];
        }

        return $result;
    }

    /** @param callable(): ?string $notify */
    private function notifySafely(callable $notify): ?string
    {
        try {
            return $notify();
        } catch (Throwable $exception) {
            error_log('notification.failed: ' . $exception::class);

            return null;
        }
    }
}
