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
use Arbeaute\Reservation\Calendar;
use Arbeaute\Reservation\LateRequestException;
use Arbeaute\Reservation\LateRequests;
use Arbeaute\Reservation\LocalTime;
use Arbeaute\Reservation\Realdeals;
use Arbeaute\Reservation\ReservationException;
use Arbeaute\Support\French;
use DateTimeImmutable;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/**
 * Ports de `createPublicAppointment`, `createLateRequest` et
 * `createPublicPackageBooking`. Les réponses gardent la forme des actions
 * serveur (`ok`, `message`, `reason`) pour que les écrans n'aient qu'à changer
 * de transport.
 */
final readonly class BookingController
{
    private const int HOUR = 3_600_000;

    public function __construct(private Services $services)
    {
    }

    public function book(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $failure = ['ok' => false, 'reason' => 'UNKNOWN', 'message' => Messages::BOOKING_FAILED];
        $input = Input::from($request);
        $pdo = $this->services->pdo();
        try {
            $withRealdeals = $input->bool('hasRealdeals');
            $serviceId = $input->string('serviceId', 191);
            $startsAt = $input->instant('startsAt');
            $details = CustomerDetails::read($input, $pdo);
        } catch (InvalidInput $invalid) {
            return Json::write($response, self::invalid($invalid, $failure), 422);
        }

        $now = $this->services->clock->now();
        if (!$this->allowed($request, 'public-booking', $details->email, 5, self::HOUR, $now)) {
            return Json::write($response, $failure, 429);
        }

        try {
            // Un soin compris dans un forfait encore actif ne se paie pas une
            // seconde fois : on redirige vers la réservation d'une séance.
            if ($details->knownCustomerId !== null && $details->knownIdentityVersion !== null && !$withRealdeals) {
                foreach (CustomerPackages::bookable($pdo, $details->knownCustomerId, $now) as $package) {
                    $covers = array_filter($package['services'], static fn (array $service): bool => $service['id'] === $serviceId) !== [];
                    if ($covers && ($package['expiresAt'] === null || new DateTimeImmutable($package['expiresAt']) >= $startsAt)) {
                        $redirect = '/reservation?' . http_build_query(['type' => 'mon-forfait', 'utiliserForfait' => $package['id'], 'serviceId' => $serviceId, 'startsAt' => LocalTime::toIso($startsAt)], '', '&', PHP_QUERY_RFC3986);

                        return $this->services->sessions()->withCustomer(
                            Json::write($response, ['ok' => false, 'reason' => 'PACKAGE_AVAILABLE', 'message' => Messages::PACKAGE_AVAILABLE, 'redirectPath' => $redirect], 409),
                            $details->knownCustomerId,
                            $details->knownIdentityVersion,
                        );
                    }
                }
            }

            $result = (new Appointments($pdo))->create([
                'serviceId' => $serviceId,
                'startsAt' => $startsAt,
                'hasRealdeals' => $withRealdeals,
                'firstName' => $details->firstName,
                'lastName' => $details->lastName,
                'email' => $details->email,
                'phone' => $details->phone,
                'comment' => $details->comment,
            ], $now);
        } catch (ReservationException $exception) {
            return Json::write($response, $exception->reason === 'REALDEALS_UNAVAILABLE'
                ? ['ok' => false, 'message' => Realdeals::UNAVAILABLE]
                : ['ok' => false, 'reason' => 'SLOT_CONFLICT', 'message' => Messages::SLOT_TAKEN], 409);
        }

        $appointment = $result['appointment'];
        $notified = $this->notifySafely(fn (): ?string => $this->services->notifier->appointmentConfirmed($appointment));
        $label = French::serviceLabel($appointment->serviceName, $appointment->categoryName);

        // La personne vient de saisir son adresse : « Mes rendez-vous » s'ouvre
        // sans la lui redemander, pour quinze minutes.
        return $this->services->sessions()->withCustomer(Json::write($response, [
            'ok' => true,
            'message' => 'Votre rendez-vous est confirmé.',
            'appointment' => [
                'serviceLabel' => $label,
                'dateLabel' => French::appointmentDate($appointment->startsAt),
                'priceLabel' => self::priceLabel($appointment),
                'startsAt' => LocalTime::toIso($appointment->startsAt),
                'endsAt' => LocalTime::toIso($appointment->endsAt),
                'calendar' => Calendar::appointment($appointment->id, $label, $appointment->startsAt, $appointment->endsAt, $now),
                'confirmationEmailTo' => $notified,
            ],
        ], 201), $result['customer']->id, $result['customer']->identityVersion);
    }

    /** Une demande n'est pas un rendez-vous : rien n'est réservé, et tout le dit. */
    public function lateRequest(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $failure = ['ok' => false, 'reason' => 'UNKNOWN', 'message' => Messages::LATE_REQUEST_FAILED];
        $input = Input::from($request);
        try {
            $withRealdeals = $input->bool('hasRealdeals');
            $serviceId = $input->string('serviceId', 191);
            $startsAt = $input->instant('startsAt');
            $details = CustomerDetails::read($input, $this->services->pdo());
        } catch (InvalidInput $invalid) {
            return Json::write($response, self::invalid($invalid, $failure), 422);
        }

        $now = $this->services->clock->now();
        // Une demande coûte l'attention d'Arzu : trois par jour au plus.
        if (!$this->allowed($request, 'late-request', $details->email, 3, 24 * self::HOUR, $now)) {
            return Json::write($response, $failure, 429);
        }

        try {
            $result = (new LateRequests($this->services->pdo()))->create([
                'serviceId' => $serviceId,
                'requestedStartsAt' => $startsAt,
                'hasRealdeals' => $withRealdeals,
                'firstName' => $details->firstName,
                'lastName' => $details->lastName,
                'email' => $details->email,
                'phone' => $details->phone,
                'comment' => $details->comment,
            ], $now);
        } catch (LateRequestException $exception) {
            return Json::write($response, match ($exception->reason) {
                'REALDEALS_UNAVAILABLE' => ['ok' => false, 'message' => Realdeals::UNAVAILABLE],
                'TOO_MANY_PENDING' => ['ok' => false, 'reason' => 'TOO_MANY', 'message' => Messages::LATE_REQUEST_TOO_MANY],
                default => ['ok' => false, 'reason' => 'SLOT_TAKEN', 'message' => Messages::LATE_REQUEST_TAKEN],
            }, 409);
        }

        $lateRequest = $result['request'];
        $acknowledged = $this->notifySafely(fn (): ?string => $this->services->notifier->lateRequestSubmitted($lateRequest, $details->email, $details->firstName, $details->lastName, $details->phone));

        return $this->services->sessions()->withCustomer(Json::write($response, [
            'ok' => true,
            'message' => 'Votre demande a été transmise.',
            'request' => [
                'serviceLabel' => French::serviceLabel($lateRequest->serviceName, $lateRequest->categoryName),
                'dateLabel' => French::appointmentDate($lateRequest->requestedStartsAt),
                'priceLabel' => $lateRequest->hasRealdeals ? Realdeals::INSTRUCTION : French::price($lateRequest->priceCents),
                'acknowledgementEmailTo' => $acknowledged,
            ],
        ], 201), $result['customer']->id, $result['customer']->identityVersion);
    }

    public function purchasePackage(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $failure = ['ok' => false, 'reason' => 'UNKNOWN', 'message' => Messages::PACKAGE_FAILED];
        $input = Input::from($request);
        try {
            $packageId = $input->string('packageId', 191);
            $serviceId = $input->string('serviceId', 191);
            $startsAt = $input->instant('startsAt');
            $installments = $input->int('installmentCount');
            if (!PackageRules::isInstallmentCount($installments)) {
                throw new InvalidInput('installmentCount');
            }
            $details = CustomerDetails::read($input, $this->services->pdo());
        } catch (InvalidInput $invalid) {
            return Json::write($response, in_array($invalid->field, ['lastName', 'phone'], true)
                ? ['ok' => false, 'reason' => 'INVALID_CUSTOMER', 'message' => 'Certaines coordonnées ne sont pas valides.']
                : $failure, 422);
        }

        $now = $this->services->clock->now();
        if (!$this->allowed($request, 'public-package', $details->email, 5, self::HOUR, $now)) {
            return Json::write($response, $failure, 429);
        }

        try {
            $result = (new PackagePurchases($this->services->pdo()))->purchaseWithFirstAppointment([
                'packageId' => $packageId,
                'serviceId' => $serviceId,
                'startsAt' => $startsAt,
                'installmentCount' => $installments,
                'firstName' => $details->firstName,
                'lastName' => $details->lastName,
                'email' => $details->email,
                'phone' => $details->phone,
                'comment' => $details->comment,
            ], $now);
        } catch (PackagePurchaseException) {
            return Json::write($response, ['ok' => false, 'reason' => 'SLOT_CONFLICT', 'message' => Messages::PACKAGE_TAKEN], 409);
        }

        $sold = $this->soldPackage($result['customerPackageId']);
        $appointment = $result['appointment'];
        $notified = $this->notifySafely(fn (): ?string => $this->services->notifier->appointmentConfirmed($appointment, [...$sold, 'isInitialAppointment' => true]));

        return $this->services->sessions()->withCustomer(Json::write($response, [
            'ok' => true,
            'message' => 'Votre forfait et votre premier rendez-vous sont confirmés.',
            'appointment' => self::packageAppointment($appointment, $sold, 'Prix total du forfait : ' . French::price($sold['priceCents']), $sold['sessionCount'] - 1, $notified, $now),
        ], 201), $result['customer']->id, $result['customer']->identityVersion);
    }

    /**
     * @param array{name: string, priceCents: int, sessionCount: int, installmentCount: int} $sold
     * @return array<string, mixed>
     */
    public static function packageAppointment(Appointment $appointment, array $sold, string $priceLabel, int $remainingCredits, ?string $notified, DateTimeImmutable $now): array
    {
        $label = French::serviceLabel($appointment->serviceName, $appointment->categoryName);

        return [
            'serviceLabel' => $label,
            'packageLabel' => $sold['name'],
            'dateLabel' => French::appointmentDate($appointment->startsAt),
            'priceLabel' => $priceLabel,
            'installmentLabel' => PackageRules::formatInstallmentChoice($sold['installmentCount']) . ' sur place',
            'startsAt' => LocalTime::toIso($appointment->startsAt),
            'endsAt' => LocalTime::toIso($appointment->endsAt),
            'calendar' => Calendar::appointment($appointment->id, $sold['name'] . ' — ' . $label, $appointment->startsAt, $appointment->endsAt, $now),
            'confirmationEmailTo' => $notified,
            'remainingCredits' => max(0, $remainingCredits),
        ];
    }

    public static function priceLabel(Appointment $appointment): string
    {
        return $appointment->hasRealdeals ? Realdeals::INSTRUCTION : French::price($appointment->priceCents);
    }

    /** @return array{name: string, priceCents: int, sessionCount: int, installmentCount: int} */
    public function soldPackage(string $customerPackageId): array
    {
        $row = Sql::rows($this->services->pdo(), 'SELECT packageNameSnapshot, packagePriceCents, sessionCountSnapshot, installmentCount FROM customer_package WHERE id = ?', [$customerPackageId])[0] ?? [];

        return [
            'name' => Row::string($row, 'packageNameSnapshot'),
            'priceCents' => Row::int($row, 'packagePriceCents'),
            'sessionCount' => Row::int($row, 'sessionCountSnapshot'),
            'installmentCount' => Row::int($row, 'installmentCount'),
        ];
    }

    /** Deux compteurs : par adresse IP et par adresse e-mail. */
    private function allowed(ServerRequestInterface $request, string $action, string $email, int $limit, int $windowMs, DateTimeImmutable $now): bool
    {
        $limiter = $this->services->rateLimiter();

        return $limiter->check("{$action}-ip", ClientIp::of($request), $limit, $windowMs, $now)->allowed
            && $limiter->check("{$action}-email", $email, $limit, $windowMs, $now)->allowed;
    }

    /**
     * Un e-mail ne fait jamais échouer une réservation déjà enregistrée.
     *
     * @param callable(): ?string $notify
     */
    private function notifySafely(callable $notify): ?string
    {
        try {
            return $notify();
        } catch (Throwable $exception) {
            error_log('notification.failed: ' . $exception::class);

            return null;
        }
    }

    /**
     * @param array<string, string|bool> $failure
     * @return array<string, string|bool>
     */
    private static function invalid(InvalidInput $invalid, array $failure): array
    {
        return in_array($invalid->field, CustomerDetails::FIELDS, true)
            ? ['ok' => false, 'reason' => 'INVALID_CUSTOMER', 'message' => Messages::INVALID_CUSTOMER]
            : $failure;
    }
}
