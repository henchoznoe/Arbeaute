<?php

declare(strict_types=1);

namespace Arbeaute\Http\Controller;

use Arbeaute\Admin\AdminReport;
use Arbeaute\Http\ClientIp;
use Arbeaute\Http\Input;
use Arbeaute\Http\InvalidInput;
use Arbeaute\Http\Json;
use Arbeaute\Http\Services;
use Arbeaute\Reservation\LocalTime;
use Arbeaute\Stats\SiteVisits;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/** La mesure des visites. Rien n'est renvoyé, et rien n'est gardé de la personne. */
final readonly class SiteVisitController
{
    private const string ROBOTS = '/bot|crawl|spider|slurp|preview|headless|lighthouse|monitor/i';

    public function __construct(private Services $services)
    {
    }

    /** `{ path, arrival?: { host?, campaign? } }`, ou `{ booking: true, arrival? }` après une réservation. */
    public function record(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $response = $response->withStatus(204);
        $agent = $request->getHeaderLine('User-Agent');
        // Arzu qui vérifie son site n'est pas une visite.
        if (preg_match(self::ROBOTS, $agent) === 1 || $this->services->sessions()->isAdmin($request)) {
            return $response;
        }
        try {
            $input = Input::from($request);
            $path = $input->optionalString('path', 200);
            $booking = $input->bool('booking');
            $arrival = $input->value('arrival');
        } catch (InvalidInput) {
            return $response;
        }
        $now = $this->services->clock->now();
        if (!$this->services->rateLimiter()->check('site-visit', ClientIp::of($request), 120, 15 * 60 * 1000, $now)->allowed) {
            return $response;
        }
        $pdo = $this->services->pdo();
        $text = static fn (string $key): ?string => is_array($arrival) && is_string($arrival[$key] ?? null) && strlen($arrival[$key]) <= 253 ? $arrival[$key] : null;
        $source = SiteVisits::source($text('host'), $text('campaign'));
        if ($booking) {
            // Page rechargée en route : l'origine n'est plus connue, et rien ne la garde.
            SiteVisits::add($pdo, 'BOOKING', is_array($arrival) ? $source : 'inconnue', $now);

            return $response;
        }
        $page = $path === null ? null : SiteVisits::page($pdo, $path);
        if ($page !== null) {
            SiteVisits::add($pdo, 'PAGE', $page, $now);
            if (is_array($arrival)) {
                SiteVisits::add($pdo, 'ARRIVAL', $source, $now);
            }
        }

        return $response;
    }

    public function report(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $now = $this->services->clock->now();
        $period = $request->getQueryParams()['period'] ?? null;
        $period = is_string($period) && AdminReport::isPeriod($period) ? $period : substr(LocalTime::localDateKey($now), 0, 7);

        return Json::write($response, ['ok' => true, ...SiteVisits::report($this->services->pdo(), $period, $now)]);
    }
}
