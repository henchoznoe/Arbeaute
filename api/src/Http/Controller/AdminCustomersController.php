<?php

declare(strict_types=1);

namespace Arbeaute\Http\Controller;

use Arbeaute\Admin\AdminCustomers;
use Arbeaute\Admin\AdminException;
use Arbeaute\Admin\AdminPackages;
use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Http\Input;
use Arbeaute\Http\InvalidInput;
use Arbeaute\Http\Json;
use Arbeaute\Http\Services;
use Arbeaute\Reservation\Identity;
use Arbeaute\Reservation\LocalTime;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Port de `lib/actions/admin-search.ts`, `admin-customers.ts` et des actions
 * de forfaits vendus de `lib/actions/packages.ts`, avec les lectures des écrans
 * « Rechercher », fiche cliente, forfait vendu et séances à décider.
 */
final readonly class AdminCustomersController
{
    private const string PACKAGE_FAILED = 'Ce changement n’a pas pu être enregistré : le forfait a changé entre-temps. Rechargez la page pour voir son état actuel.';
    private const string NOT_FOUND = 'Cette fiche n’existe plus. Revenez à la recherche.';

    public function __construct(private Services $services)
    {
    }

    /** L'écran « Rechercher » : la liste des soins pour le filtre, et la première page de chaque onglet. */
    public function search(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $pdo = $this->services->pdo();

        return Json::write($response, [
            'ok' => true,
            'services' => array_map(static fn (array $row): array => [
                'id' => Row::string($row, 'id'),
                'name' => Row::string($row, 'name'),
                'isArchived' => Row::bool($row, 'isArchived'),
                'category' => Row::nullableString($row, 'categoryName') === null ? null : ['name' => Row::string($row, 'categoryName')],
            ], Sql::rows($pdo, 'SELECT s.id, s.name, s.isArchived, c.name AS categoryName FROM service s LEFT JOIN service_category c ON c.id = s.categoryId ORDER BY c.sortOrder IS NULL, c.sortOrder, s.sortOrder, s.name')),
            'appointments' => AdminCustomers::searchAppointments($pdo, ['query' => '', 'serviceId' => null, 'status' => null, 'source' => null, 'from' => null, 'to' => null, 'page' => 1]),
            'customers' => AdminCustomers::searchCustomers($pdo, '', 1),
        ]);
    }

    public function searchAppointments(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $query = $request->getQueryParams();
        $text = static fn (string $name): ?string => isset($query[$name]) && is_string($query[$name]) && $query[$name] !== '' ? $query[$name] : null;
        $page = (int) ($text('page') ?? '1');
        $from = $text('from');
        $to = $text('to');
        $status = $text('status');
        $source = $text('source');
        if (mb_strlen((string) $text('query')) > 100 || $page < 1 || $page > 500
            || ($from !== null && !LocalTime::isDateKey($from)) || ($to !== null && !LocalTime::isDateKey($to)) || ($from !== null && $to !== null && $from > $to)
            || ($status !== null && !in_array($status, ['CONFIRMED', 'CANCELLED', 'COMPLETED', 'NO_SHOW'], true))
            || ($source !== null && !in_array($source, ['PUBLIC', 'ADMIN'], true))) {
            return Json::write($response, ['ok' => false, 'message' => 'Un des filtres n’est pas valable. Réinitialisez-les, puis relancez la recherche.'], 400);
        }
        $result = AdminCustomers::searchAppointments($this->services->pdo(), [
            'query' => $text('query') ?? '',
            'serviceId' => $text('serviceId'),
            'status' => $status,
            'source' => $source,
            'from' => $from,
            'to' => $to,
            'page' => $page,
        ]);

        return Json::write($response, ['ok' => true, 'message' => $result['totalCount'] . ' rendez-vous trouvé' . ($result['totalCount'] > 1 ? 's' : '') . '.', 'result' => $result]);
    }

    public function searchCustomers(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $query = $request->getQueryParams();
        $text = is_string($query['query'] ?? null) ? $query['query'] : '';
        $page = (int) (is_string($query['page'] ?? null) ? $query['page'] : '1');
        if (mb_strlen(trim($text)) > 100 || $page < 1 || $page > 500) {
            return Json::write($response, ['ok' => false, 'message' => 'Cette recherche n’est pas valable. Effacez-la, puis recommencez.'], 400);
        }
        $result = AdminCustomers::searchCustomers($this->services->pdo(), $text, $page);
        $total = $result['totalCount'];

        return Json::write($response, ['ok' => true, 'message' => sprintf('%d client%s trouvé%s.', $total, $total > 1 ? 's' : '', $total > 1 ? 's' : ''), 'result' => $result]);
    }

    /** @param array<string, string> $args */
    public function profile(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $pdo = $this->services->pdo();
        $profile = AdminCustomers::profile($pdo, $args['id'] ?? '', $this->services->clock->now());
        if ($profile === null) {
            return Json::write($response, ['ok' => false, 'message' => self::NOT_FOUND], 404);
        }

        return Json::write($response, [
            'ok' => true,
            'profile' => $profile,
            'customerPackages' => AdminPackages::forCustomer($pdo, $args['id'] ?? ''),
            'packageTemplates' => AdminPackages::offerable($pdo),
        ]);
    }

    /** @param array<string, string> $args */
    public function saveProfile(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        try {
            $input = Input::from($request);
            $fields = [
                'firstName' => $input->optionalString('firstName', 100),
                'lastName' => $input->string('lastName', 100),
                'email' => Identity::normalizeEmail($input->string('email', 254)),
                'phone' => Identity::normalizePhone($input->string('phone', 40)),
                'internalNote' => $input->optionalString('internalNote', 2000),
                'preferences' => $input->optionalString('preferences', 500),
            ];
        } catch (InvalidInput | InvalidArgumentException) {
            return Json::write($response, ['ok' => false, 'message' => 'Certaines informations sont incomplètes ou mal formées. Corrigez les champs signalés, puis réessayez.'], 400);
        }
        try {
            $updated = AdminCustomers::update($this->services->pdo(), $args['id'] ?? '', $fields, $this->services->clock->now());
        } catch (AdminException $exception) {
            return Json::write($response, ['ok' => false, 'message' => $exception->reason === AdminException::IDENTITY_CONFLICT
                ? 'Cette adresse e-mail est déjà celle d’un autre client. Ouvrez ce client-là pour le modifier, ou saisissez une autre adresse.'
                : 'Le client n’a pas pu être enregistré. Réessayez ; si cela recommence, notez l’heure et prévenez Noé.'], 409);
        }

        // Le comportement n'est pas un choix : le message est le seul endroit
        // qui l'explique, sans nommer ni copie ni propagation.
        $message = $updated === 0 ? 'Client enregistré.' : 'Client enregistré. '
            . ($updated === 1 ? 'Son rendez-vous à venir porte' : "Ses {$updated} rendez-vous à venir portent")
            . ' les nouvelles coordonnées ; les rendez-vous passés gardent celles d’alors.';

        return Json::write($response, ['ok' => true, 'message' => $message]);
    }

    /** @param array<string, string> $args */
    public function openPackage(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        try {
            $input = Input::from($request);
            $id = AdminPackages::open($this->services->pdo(), $args['id'] ?? '', $input->string('packageId', 191), $input->int('installmentCount'));
        } catch (InvalidInput | AdminException) {
            return Json::write($response, ['ok' => false, 'message' => 'Ce forfait ne peut pas être ouvert : il a été retiré, ou un de ses soins n’est plus proposé.'], 409);
        }

        return Json::write($response, ['ok' => true, 'id' => $id]);
    }

    /** @param array<string, string> $args */
    public function customerPackage(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $detail = AdminPackages::detail($this->services->pdo(), $args['id'] ?? '', $this->services->clock->now());

        return $detail === null
            ? Json::write($response, ['ok' => false, 'message' => self::NOT_FOUND], 404)
            : Json::write($response, ['ok' => true, 'item' => $detail, 'now' => LocalTime::toIso($this->services->clock->now())]);
    }

    /** @param array<string, string> $args */
    public function setInstallments(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        return $this->packageChange($response, fn () => AdminPackages::setInstallments($this->services->pdo(), $args['id'] ?? '', Input::from($request)->int('installmentCount')));
    }

    /** @param array<string, string> $args */
    public function extend(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        return $this->packageChange($response, fn () => AdminPackages::extend($this->services->pdo(), $args['id'] ?? '', Input::from($request)->string('expiresOn', 10)));
    }

    /** @param array<string, string> $args */
    public function cancelPackage(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        return $this->packageChange($response, fn () => AdminPackages::cancel($this->services->pdo(), $args['id'] ?? '', $this->services->clock->now()));
    }

    /** @param array<string, string> $args */
    public function attach(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        return $this->packageChange($response, function () use ($request, $args): void {
            $body = $request->getParsedBody();
            $ids = is_array($body) && is_array($body['appointmentIds'] ?? null) ? array_values(array_filter($body['appointmentIds'], 'is_string')) : [];
            AdminPackages::attach($this->services->pdo(), $args['id'] ?? '', $ids, $this->services->clock->now());
        });
    }

    /** @param array<string, string> $args */
    public function decide(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        return $this->packageChange($response, fn () => AdminPackages::decideCredit($this->services->pdo(), $args['id'] ?? '', Input::from($request)->string('decision', 16)));
    }

    /** @param array<string, string> $args */
    public function detach(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        return $this->packageChange($response, fn () => AdminPackages::detach($this->services->pdo(), $args['id'] ?? '', $this->services->clock->now()));
    }

    public function credits(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return Json::write($response, ['ok' => true, 'sessions' => AdminPackages::pendingDecisions($this->services->pdo())]);
    }

    /** @param callable(): void $change */
    private function packageChange(ResponseInterface $response, callable $change): ResponseInterface
    {
        try {
            $change();
        } catch (InvalidInput | AdminException) {
            return Json::write($response, ['ok' => false, 'message' => self::PACKAGE_FAILED], 409);
        }

        return Json::write($response, ['ok' => true, 'message' => 'C’est enregistré.']);
    }
}
