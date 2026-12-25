<?php

declare(strict_types=1);

namespace Arbeaute\Http\Controller;

use Arbeaute\Catalog\PublicCatalog;
use Arbeaute\Catalog\PublicPages;
use Arbeaute\Catalog\Publication;
use Arbeaute\Database\Sql;
use Arbeaute\Http\ClientIp;
use Arbeaute\Http\Input;
use Arbeaute\Http\InvalidInput;
use Arbeaute\Http\Json;
use Arbeaute\Http\Services;
use Arbeaute\Reservation\Availability\Availability;
use Arbeaute\Reservation\Availability\BookedAppointment;
use Arbeaute\Reservation\Availability\NextSlot;
use Arbeaute\Reservation\Availability\PdoWindowLoader;
use Arbeaute\Reservation\Availability\ServiceTimings;
use Arbeaute\Reservation\Availability\WindowRequest;
use Arbeaute\Reservation\BookableService;
use Arbeaute\Reservation\BookingSettings;
use Arbeaute\Reservation\Identity;
use Arbeaute\Reservation\LocalTime;
use Arbeaute\Reservation\OpeningHours;
use Arbeaute\Reservation\Visit;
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

    /** `/sitemap.xml`, à jour dès qu'une prestation change. */
    public function sitemap(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $response->getBody()->write(PublicPages::sitemap($this->services->pdo(), $this->services->config->siteOrigin));

        return $response->withHeader('Content-Type', 'application/xml; charset=utf-8');
    }

    /**
     * `/prestations/…` sans page prérendue (voir `public/.htaccess`) : une
     * prestation ajoutée depuis la dernière nuit reçoit la coquille, que le
     * navigateur remplit ; toute autre adresse reste un vrai 404.
     *
     * @param array<string, string> $args
     */
    public function treatment(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $exists = isset(PublicPages::treatments($this->services->pdo())[$args['slug'] ?? '']);
        $response->getBody()->write((string) file_get_contents($this->services->config->webDirectory() . ($exists ? '/__spa-fallback.html' : '/404/index.html')));

        return $response->withStatus($exists ? 200 : 404)->withHeader('Content-Type', 'text/html; charset=utf-8');
    }

    /**
     * `?from=YYYY-MM-DD` avec `serviceId=…[&realdeals=1]`, ou
     * `services=…[&vouchers=…][&busy=…]` — trois semaines autour de `from`.
     */
    public function availability(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $from = self::from($request);
        $start = $from === null ? null : LocalTime::addLocalDays($from, -self::WEEK);
        $search = $start === null ? null : $this->search($request, $start, LocalTime::addLocalDays($start, self::WINDOW - 1));
        if ($search === null) {
            return Json::write($response, ['days' => (object) []]);
        }
        $days = (new Availability(new PdoWindowLoader($this->services->pdo())))->availabilityByDate($search['request'], $this->services->clock->now(), $search['settings']);
        $visit = $search['visit'] === null ? [] : ['visit' => $search['visit']];

        return Json::write($response, ['days' => (object) $days, ...$visit]);
    }

    public function nextSlot(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $from = self::from($request);
        $search = $from === null ? null : $this->search($request, $from, $from);
        $next = $search === null ? null : (new Availability(new PdoWindowLoader($this->services->pdo())))
            ->nextAvailable($search['request'], $this->services->clock->now(), $search['settings']);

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

    private static function from(ServerRequestInterface $request): ?string
    {
        $from = $request->getQueryParams()['from'] ?? null;

        return is_string($from) && LocalTime::isDateKey($from) ? $from : null;
    }

    /**
     * Ce qu'il faut chercher ; `null` quand la requête est illisible ou qu'un
     * soin ne se réserve pas. `visit` n'existe que pour la forme `services=`.
     *
     * @return array{request: WindowRequest, settings: BookingSettings, visit: array{offsets: list<int>, durationMinutes: int}|null}|null
     */
    private function search(ServerRequestInterface $request, string $from, string $to): ?array
    {
        $query = $request->getQueryParams();
        $pdo = $this->services->pdo();

        if (!array_key_exists('services', $query)) {
            $serviceId = $query['serviceId'] ?? null;
            if (!is_string($serviceId) || $serviceId === '' || strlen($serviceId) > 191) {
                return null;
            }

            return [
                'request' => new WindowRequest($serviceId, $from, $to, withRealdeals: ($query['realdeals'] ?? null) === '1'),
                'settings' => BookingSettings::load($pdo),
                'visit' => null,
            ];
        }

        $ids = $query['services'];
        $vouchers = $query['vouchers'] ?? '';
        $busy = $query['busy'] ?? '';
        if (!is_string($ids) || !is_string($vouchers) || !is_string($busy)) {
            return null;
        }
        try {
            $vouchers = explode(',', $vouchers);
            $choices = VisitInput::choices(array_map(static fn (string $id): array => ['serviceId' => $id, 'hasRealdeals' => in_array($id, $vouchers, true)], explode(',', $ids)));
            $taken = VisitInput::busy($busy);
        } catch (InvalidInput) {
            return null;
        }

        $services = Visit::services($pdo, $choices);
        if ($services === null) {
            return null;
        }
        $booked = [];
        foreach ($taken as $entry) {
            $timings = [];
            foreach ($entry['serviceIds'] as $id) {
                // Sans savoir si un bon a servi : un soin masqué compte aussi.
                $service = BookableService::find($pdo, $id, false) ?? BookableService::find($pdo, $id, true);
                if ($service === null) {
                    return null;
                }
                $timings[] = $service->timings();
            }
            $visit = Visit::timings($timings);
            $booked[] = new BookedAppointment($entry['startsAt'], $entry['startsAt']->modify("+{$visit->durationMinutes} minutes"));
        }

        $each = array_map(static fn (BookableService $service): ServiceTimings => $service->timings(), $services);
        $timings = Visit::timings($each);
        $settings = BookingSettings::load($pdo);

        return [
            'request' => new WindowRequest($services[0]->id, $from, $to, timings: $timings, validUntil: Visit::validUntil($services, $choices), busy: $booked),
            // Une demande sur appel ne porte que sur un soin à une seule date.
            'settings' => count($services) > 1 || $booked !== [] ? $settings->withoutLateRequests() : $settings,
            'visit' => ['offsets' => Visit::offsets($each), 'durationMinutes' => $timings->durationMinutes],
        ];
    }
}
