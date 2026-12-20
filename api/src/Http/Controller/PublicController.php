<?php

declare(strict_types=1);

namespace Arbeaute\Http\Controller;

use Arbeaute\Catalog\PublicCatalog;
use Arbeaute\Catalog\Publication;
use Arbeaute\Database\Sql;
use Arbeaute\Http\ClientIp;
use Arbeaute\Http\Input;
use Arbeaute\Http\InvalidInput;
use Arbeaute\Http\Json;
use Arbeaute\Http\Services;
use Arbeaute\Reservation\Availability\Availability;
use Arbeaute\Reservation\Availability\NextSlot;
use Arbeaute\Reservation\Availability\PdoWindowLoader;
use Arbeaute\Reservation\Availability\WindowRequest;
use Arbeaute\Reservation\BookingSettings;
use Arbeaute\Reservation\Identity;
use Arbeaute\Reservation\LocalTime;
use Arbeaute\Reservation\OpeningHours;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/** Ce que le site public lit sans session : catalogue, horaires, créneaux. */
final readonly class PublicController
{
    /** Jours affichés d'un coup par le calendrier public. */
    public const int WEEK = 7;

    /**
     * La semaine affichée, plus celle d'avant et celle d'après : le moteur fait
     * quatre requêtes quelle que soit la longueur, et les flèches du
     * calendrier deviennent instantanées. Ce n'est pas un cache — le client
     * redemande la semaine où il arrive.
     */
    public const int WINDOW = self::WEEK * 3;

    public function __construct(private Services $services)
    {
    }

    /**
     * Tout ce que le build prérend, et ce que les pages relisent au chargement
     * pour montrer les prix du moment.
     */
    public function catalog(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $pdo = $this->services->pdo();
        $settings = BookingSettings::load($pdo);
        $limits = LocalTime::bookingDateLimits($this->services->clock->now(), $settings->bookingHorizonMonths);

        return Json::write($response, [
            // Instant de lecture : le site publié depuis ce catalogue contient
            // toute modification antérieure (voir `Publication::markPublished`).
            'generatedAt' => Publication::now($pdo),
            'categories' => PublicCatalog::categories($pdo),
            'bookableServices' => PublicCatalog::bookableServices($pdo),
            'packages' => PublicCatalog::packages($pdo),
            'openingHours' => OpeningHours::load($pdo),
            'sitemap' => PublicCatalog::sitemapEntries($pdo),
            'booking' => [
                'min' => $limits['min'],
                'max' => $limits['max'],
                'minBookingNoticeLabel' => BookingSettings::formatNotice($settings->minBookingNoticeHours),
                'bookingHorizonLabel' => BookingSettings::formatHorizon($settings->bookingHorizonMonths),
                'customerChangeCutoffLabel' => LocalTime::CUSTOMER_CHANGE_CUTOFF_HOURS . ' heures',
                'lateRequestsEnabled' => $settings->lateRequestsEnabled,
                'emailsEnabled' => $this->services->config->emailsEnabled(),
            ],
        ]);
    }

    /** `?serviceId=…&from=YYYY-MM-DD[&realdeals=1]` — trois semaines autour de `from`. */
    public function availability(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        [$serviceId, $from, $withRealdeals] = self::query($request);
        if ($serviceId === null || $from === null) {
            return Json::write($response, ['days' => (object) []]);
        }
        $start = LocalTime::addLocalDays($from, -self::WEEK);
        $request = new WindowRequest($serviceId, $start, LocalTime::addLocalDays($start, self::WINDOW - 1), withRealdeals: $withRealdeals);
        $days = (new Availability(new PdoWindowLoader($this->services->pdo())))->availabilityByDate($request, $this->services->clock->now(), BookingSettings::load($this->services->pdo()));

        return Json::write($response, ['days' => (object) $days]);
    }

    public function nextSlot(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        [$serviceId, $from, $withRealdeals] = self::query($request);
        $next = $serviceId === null || $from === null ? null : (new Availability(new PdoWindowLoader($this->services->pdo())))
            ->nextAvailable(new WindowRequest($serviceId, $from, $from, withRealdeals: $withRealdeals), $this->services->clock->now(), BookingSettings::load($this->services->pdo()));

        return Json::write($response, ['next' => self::nextPayload($next)]);
    }

    /**
     * Cette adresse est-elle déjà celle d'un client ? Ne rend qu'un booléen,
     * jamais un nom ni un numéro, et répond « inconnu » au moindre doute : le
     * second formulaire s'affiche alors et la réservation aboutit quand même.
     */
    public function lookupCustomer(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        try {
            $limit = $this->services->rateLimiter()->check('customer-lookup', ClientIp::of($request), 10, 15 * 60 * 1000, $this->services->clock->now());
            if (!$limit->allowed) {
                return Json::write($response, ['known' => false]);
            }
            $email = Identity::normalizeEmail(Input::from($request)->string('email', 254));
            $known = Sql::int($this->services->pdo(), 'SELECT COUNT(*) FROM customer WHERE emailNormalized = ? AND anonymizedAt IS NULL', [$email]) > 0;
        } catch (InvalidInput | InvalidArgumentException) {
            $known = false;
        }

        return Json::write($response, ['known' => $known]);
    }

    /** @return array{dateKey: string, slot: \Arbeaute\Reservation\Availability\Slot}|null */
    public static function nextPayload(?NextSlot $next): ?array
    {
        return $next === null ? null : ['dateKey' => $next->dateKey, 'slot' => $next->slot];
    }

    /** @return array{?string, ?string, bool} */
    private static function query(ServerRequestInterface $request): array
    {
        $query = $request->getQueryParams();
        $serviceId = $query['serviceId'] ?? null;
        $from = $query['from'] ?? null;

        return [
            is_string($serviceId) && $serviceId !== '' && strlen($serviceId) <= 191 ? $serviceId : null,
            is_string($from) && LocalTime::isDateKey($from) ? $from : null,
            ($query['realdeals'] ?? null) === '1',
        ];
    }
}
