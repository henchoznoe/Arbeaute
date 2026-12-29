<?php

declare(strict_types=1);

namespace Arbeaute\Http\Controller;

use Arbeaute\Admin\AdminActivity;
use Arbeaute\Admin\AdminData;
use Arbeaute\Admin\AdminEmails;
use Arbeaute\Admin\AdminException;
use Arbeaute\Audit\Audit;
use Arbeaute\Http\Input;
use Arbeaute\Http\InvalidInput;
use Arbeaute\Http\Json;
use Arbeaute\Http\Services;
use Arbeaute\Reservation\Identity;
use Arbeaute\Reservation\LocalTime;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Le fil « Activité », les téléchargements CSV et l'effacement des
 * coordonnées. Port de `lib/admin/activity.ts`, de la route
 * `app/admin/data/export/[type]` et de `lib/actions/admin-data.ts`.
 */
final readonly class AdminDataController
{
    private const string BAD_EMAIL = 'Cette adresse e-mail n’est pas au bon format. Corrigez-la, puis réessayez.';

    public function __construct(private Services $services)
    {
    }

    public function activity(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $topic = self::text($request, 'topic');
        $actor = self::text($request, 'actor');
        $from = self::text($request, 'from');
        $to = self::text($request, 'to');
        // Une borne illisible ou des bornes inversées : pas de filtre de date.
        $validDates = ($from === '' || LocalTime::isDateKey($from)) && ($to === '' || LocalTime::isDateKey($to)) && ($from === '' || $to === '' || $from <= $to);
        $filters = [
            'topic' => array_key_exists($topic, AdminActivity::TOPICS) ? $topic : 'all',
            'actor' => array_key_exists($actor, AdminActivity::ACTORS) ? $actor : 'all',
            'q' => self::text($request, 'q'),
            'from' => $validDates && $from !== '' ? $from : null,
            'to' => $validDates && $to !== '' ? $to : null,
        ];

        return Json::write($response, ['ok' => true, ...$filters, ...AdminActivity::page($this->services->pdo(), $filters, self::pageNumber($request))]);
    }

    /**
     * Téléchargement ouvert par une navigation, hors du groupe `AdminOnly` :
     * une session expirée renvoie vers la connexion et un refus vers l'écran
     * « Données », jamais vers une page de JSON.
     *
     * @param array<string, string> $args
     */
    public function export(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $account = $this->services->sessions()->admin($request);

        return $account === null
            ? self::redirect($response, '/admin/login')
            : Audit::actingAs($account, fn (): ResponseInterface => $this->exportFile($request, $response, $args['type'] ?? ''));
    }

    private function exportFile(ServerRequestInterface $request, ResponseInterface $response, string $type): ResponseInterface
    {
        $pdo = $this->services->pdo();
        $query = $request->getQueryParams();
        $text = static fn (string $name): ?string => is_string($query[$name] ?? null) && $query[$name] !== '' ? $query[$name] : null;
        $today = LocalTime::localDateKey($this->services->clock->now());

        switch ($type) {
            case 'appointments':
                $year = $text('year');
                if ($year !== null && (preg_match('/^\d{4}$/', $year) !== 1 || (int) $year < 1900 || $year > substr($today, 0, 4))) {
                    return self::redirect($response, '/admin/data?export=periode');
                }
                $from = $year !== null ? "{$year}-01-01" : $text('from');
                $to = $year !== null ? "{$year}-12-31" : $text('to');
                if (($from !== null && !LocalTime::isDateKey($from)) || ($to !== null && !LocalTime::isDateKey($to)) || ($from !== null && $to !== null && $from > $to)) {
                    return self::redirect($response, '/admin/data?export=periode');
                }
                $status = $text('status');
                if ($status !== null && !in_array($status, AdminData::STATUSES, true)) {
                    return self::redirect($response, '/admin/data?export=statut');
                }

                return $this->download($response, 'appointments', $year !== null ? "Rendez-vous {$year}" : 'Rendez-vous', AdminData::appointmentsCsv($pdo, ['from' => $from, 'to' => $to, 'status' => $status, 'activityOnly' => $year !== null]), $year !== null ? "rendez-vous-{$year}" : 'rendez-vous', $today);
            case 'customers':
                return $this->download($response, 'customers', 'Clients', AdminData::customersCsv($pdo), 'clients', $today);
            case 'catalog':
                return $this->download($response, 'catalog', 'Prestations', AdminData::catalogCsv($pdo), 'catalogue', $today);
            case 'packages':
                return $this->download($response, 'packages', 'Forfaits', AdminData::packagesCsv($pdo), 'forfaits', $today);
            case 'package-sessions':
                return $this->download($response, 'package-sessions', 'Séances de forfaits', AdminData::packageSessionsCsv($pdo), 'seances-forfaits', $today);
            default:
                return self::redirect($response, '/admin/data?export=introuvable');
        }
    }

    public function previewAnonymization(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        try {
            $email = Identity::normalizeEmail(Input::from($request)->string('email', 254));
        } catch (InvalidInput | \InvalidArgumentException) {
            return Json::write($response, ['ok' => false, 'message' => self::BAD_EMAIL], 400);
        }
        $preview = AdminData::anonymizationPreview($this->services->pdo(), $email);
        if ($preview === null) {
            return Json::write($response, ['ok' => false, 'message' => 'Aucun client ne correspond à cette adresse. Recopiez-la depuis un de ses rendez-vous.'], 404);
        }

        return Json::write($response, ['ok' => true, 'message' => 'Client trouvé.', 'preview' => $preview]);
    }

    public function anonymize(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        try {
            $input = Input::from($request);
            AdminData::anonymize($this->services->pdo(), $input->string('customerId', 191), $input->secret('confirmation', 100));
        } catch (InvalidInput) {
            return Json::write($response, ['ok' => false, 'message' => 'La phrase recopiée ne correspond pas. Recopiez-la exactement, accents compris.'], 400);
        } catch (AdminException $exception) {
            return Json::write($response, ['ok' => false, 'message' => $exception->reason === 'invalid-confirmation'
                ? 'La phrase ne correspond plus au nombre de rendez-vous. Relancez l’aperçu.'
                : 'Les coordonnées de ce client ne peuvent plus être effacées.'], 409);
        }

        return Json::write($response, ['ok' => true, 'message' => 'Les coordonnées sont effacées.']);
    }

    public function emails(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $customer = self::text($request, 'customer');

        return Json::write($response, ['ok' => true, ...AdminEmails::overview(
            $this->services->pdo(),
            $this->services->config,
            $this->services->clock,
            self::text($request, 'filter'),
            self::text($request, 'q'),
            $customer === '' ? null : $customer,
            self::pageNumber($request),
        )]);
    }

    /** @param array<string, string> $args */
    public function resendEmail(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $result = AdminEmails::resend($this->services->pdo(), $args['id'] ?? '', $this->services->config, $this->services->clock, $this->services->mailer());

        return Json::write($response, $result, $result['ok'] ? 200 : 409);
    }

    private static function pageNumber(ServerRequestInterface $request): int
    {
        $page = self::text($request, 'page');

        return preg_match('/^\d{1,6}$/', $page) === 1 ? (int) $page : 1;
    }

    /** Un paramètre de l'adresse, vide s'il manque. */
    private static function text(ServerRequestInterface $request, string $name): string
    {
        $value = $request->getQueryParams()[$name] ?? null;

        return is_string($value) ? mb_substr(trim($value), 0, 191) : '';
    }

    /** Une liste de coordonnées ne sort pas sans laisser de trace : elle s'écrit d'abord. */
    private function download(ResponseInterface $response, string $type, string $label, string $csv, string $name, string $today): ResponseInterface
    {
        Audit::write($this->services->pdo(), 'ADMIN', 'admin', 'EXPORT', $type, 'DOWNLOADED', $label);

        return self::csv($response, $csv, $name, $today);
    }

    private static function csv(ResponseInterface $response, string $csv, string $name, string $today): ResponseInterface
    {
        $response->getBody()->write($csv);

        return $response
            ->withHeader('Content-Type', 'text/csv; charset=utf-8')
            ->withHeader('Content-Disposition', "attachment; filename=\"arbeaute-{$name}-{$today}.csv\"")
            ->withHeader('Cache-Control', 'private, no-store, max-age=0');
    }

    private static function redirect(ResponseInterface $response, string $location): ResponseInterface
    {
        return $response->withStatus(303)->withHeader('Location', $location)->withHeader('Cache-Control', 'no-store');
    }
}
