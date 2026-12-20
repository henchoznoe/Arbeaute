<?php

declare(strict_types=1);

namespace Arbeaute\Http\Controller;

use Arbeaute\Admin\AdminException;
use Arbeaute\Catalog\AdminCatalog;
use Arbeaute\Catalog\AdminPackageOffers;
use Arbeaute\Catalog\Publication;
use Arbeaute\Database\Sql;
use Arbeaute\Http\Input;
use Arbeaute\Http\InvalidInput;
use Arbeaute\Http\Json;
use Arbeaute\Http\Services;
use Arbeaute\Media\MediaException;
use Arbeaute\Media\MediaStore;
use Arbeaute\Reservation\LocalTime;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;

/**
 * Le catalogue de l'administration : groupes, prestations, forfaits proposés,
 * photos et formulaires de consentement. Port de `lib/actions/catalog.ts` et
 * du début de `lib/actions/packages.ts`.
 *
 * Les écrans reçoivent l'état de la publication : ce qui change ici n'est
 * visible sur le site qu'après la reconstruction lancée par `cron.php publish`.
 */
final readonly class AdminCatalogController
{
    private const string INVALID = 'Vérifiez les champs du formulaire : l’un d’eux est vide ou trop long.';
    private const string GONE = 'Cette fiche n’existe plus. Revenez à la liste.';
    private const array FILE_ERRORS = [
        MediaException::INVALID_IMAGE => 'Choisissez une image JPEG, PNG ou WebP de maximum 5 Mo.',
        MediaException::IMAGE_TOO_LARGE => 'Cette image est trop grande pour être préparée. Envoyez une version plus petite (moins de 40 mégapixels).',
        MediaException::INVALID_PDF => 'Choisissez un fichier PDF de maximum 10 Mo.',
        MediaException::UNSUPPORTED => 'L’hébergement ne sait pas préparer les images pour le moment. Rien n’a été enregistré.',
        MediaException::WRITE_FAILED => 'L’envoi a échoué. Réessayez.',
    ];

    public function __construct(private Services $services)
    {
    }

    public function catalog(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $pdo = $this->services->pdo();

        return Json::write($response, ['ok' => true, 'categories' => AdminCatalog::overview($pdo), 'publication' => Publication::status($pdo)]);
    }

    public function serviceForm(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return Json::write($response, ['ok' => true, 'service' => null, 'categories' => AdminCatalog::categoryOptions($this->services->pdo(), true)]);
    }

    /** @param array<string, string> $args */
    public function service(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $pdo = $this->services->pdo();
        $service = AdminCatalog::service($pdo, $args['id'] ?? '');
        if ($service === null) {
            return Json::write($response, ['ok' => false, 'message' => self::GONE], 404);
        }

        return Json::write($response, [
            'ok' => true,
            'service' => $service,
            'categories' => AdminCatalog::categoryOptions($pdo, false),
            'publication' => Publication::status($pdo),
        ]);
    }

    /** @param array<string, string> $args */
    public function saveCategory(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        try {
            $input = Input::from($request);
            AdminCatalog::saveCategory($this->services->pdo(), $args['id'] ?? null, [
                'name' => $input->string('name', 100),
                'description' => $input->optionalString('description', 500),
                'color' => self::color($input),
            ]);
        } catch (InvalidInput) {
            return Json::write($response, ['ok' => false, 'message' => self::INVALID], 400);
        } catch (AdminException) {
            return Json::write($response, ['ok' => false, 'message' => self::GONE], 404);
        }

        return Json::write($response, ['ok' => true]);
    }

    /** @param array<string, string> $args */
    public function toggleCategory(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        return $this->simple($response, fn () => AdminCatalog::toggleCategory($this->services->pdo(), $args['id'] ?? ''));
    }

    /** @param array<string, string> $args */
    public function moveCategory(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        return $this->simple($response, fn () => AdminCatalog::moveCategory($this->services->pdo(), $args['id'] ?? '', self::direction($request)));
    }

    /** @param array<string, string> $args */
    public function saveService(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        try {
            $id = AdminCatalog::saveService($this->services->pdo(), $args['id'] ?? null, self::serviceValues(Input::from($request)));
        } catch (InvalidInput | AdminException $exception) {
            $missing = $exception instanceof AdminException && $exception->reason === AdminException::NOT_FOUND;

            return Json::write($response, ['ok' => false, 'message' => $missing ? self::GONE : self::INVALID], $missing ? 404 : 400);
        }

        return Json::write($response, ['ok' => true, 'id' => $id]);
    }

    /** @param array<string, string> $args */
    public function duplicateService(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        try {
            $id = AdminCatalog::duplicateService($this->services->pdo(), $args['id'] ?? '');
        } catch (AdminException) {
            return Json::write($response, ['ok' => false, 'message' => self::GONE], 404);
        }

        return Json::write($response, ['ok' => true, 'id' => $id]);
    }

    /** @param array<string, string> $args */
    public function toggleServiceArchive(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        return $this->simple($response, fn () => AdminCatalog::toggleServiceArchive($this->services->pdo(), $args['id'] ?? ''));
    }

    /** @param array<string, string> $args */
    public function moveService(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        return $this->simple($response, fn () => AdminCatalog::moveService($this->services->pdo(), $args['id'] ?? '', self::direction($request)));
    }

    /** @param array<string, string> $args */
    public function deleteService(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $pdo = $this->services->pdo();
        try {
            $files = AdminCatalog::deleteService($pdo, $args['id'] ?? '');
        } catch (AdminException $exception) {
            return Json::write($response, ['ok' => false, 'message' => $exception->reason === 'in-use'
                ? 'Impossible de supprimer : cette prestation a déjà été réservée au moins une fois. Archivez-la plutôt pour la retirer sans perdre l’historique des rendez-vous.'
                : 'Cette prestation n’existe plus. Revenez à la liste des soins.'], 409);
        }
        foreach ($files as $file) {
            $this->forget($file);
        }

        return Json::write($response, ['ok' => true, 'message' => 'Prestation supprimée.']);
    }

    /** @param array<string, string> $args */
    public function uploadServiceImage(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        return $this->upload($request, $response, 'services', fn (string $url): ?string => AdminCatalog::setServiceFile($this->services->pdo(), $args['id'] ?? '', 'imageUrl', $url), $args['id'] ?? '', false);
    }

    /** @param array<string, string> $args */
    public function removeServiceImage(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        return $this->remove($response, fn (): ?string => AdminCatalog::setServiceFile($this->services->pdo(), $args['id'] ?? '', 'imageUrl', null));
    }

    /** @param array<string, string> $args */
    public function uploadConsentForm(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        return $this->upload($request, $response, 'consent', fn (string $url): ?string => AdminCatalog::setServiceFile($this->services->pdo(), $args['id'] ?? '', 'consentFormUrl', $url), $args['id'] ?? '', true);
    }

    /** @param array<string, string> $args */
    public function removeConsentForm(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        return $this->remove($response, fn (): ?string => AdminCatalog::setServiceFile($this->services->pdo(), $args['id'] ?? '', 'consentFormUrl', null));
    }

    public function packages(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $pdo = $this->services->pdo();

        return Json::write($response, ['ok' => true, 'packages' => AdminPackageOffers::list($pdo), 'publication' => Publication::status($pdo)]);
    }

    public function packageForm(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return Json::write($response, ['ok' => true, 'item' => null, 'services' => AdminPackageOffers::serviceOptions($this->services->pdo())]);
    }

    /** @param array<string, string> $args */
    public function package(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $pdo = $this->services->pdo();
        $item = AdminPackageOffers::detail($pdo, $args['id'] ?? '');
        if ($item === null) {
            return Json::write($response, ['ok' => false, 'message' => self::GONE], 404);
        }

        return Json::write($response, ['ok' => true, 'item' => $item, 'services' => AdminPackageOffers::serviceOptions($pdo), 'publication' => Publication::status($pdo)]);
    }

    /** @param array<string, string> $args */
    public function savePackage(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $body = $request->getParsedBody();
        $serviceIds = is_array($body) && is_array($body['serviceIds'] ?? null) ? array_values(array_filter($body['serviceIds'], 'is_string')) : [];
        try {
            $input = Input::from($request);
            $id = AdminPackageOffers::save($this->services->pdo(), $args['id'] ?? null, [
                'name' => $input->string('name', 150),
                'description' => $input->optionalString('description', 5000),
                'priceCents' => self::bounded($input->int('priceCents'), 0, 10_000_000),
                'sessionCount' => self::bounded($input->int('sessionCount'), 1, 100),
                'validityMonths' => self::bounded($input->int('validityMonths'), 1, 60),
                'isVisible' => $input->bool('isVisible'),
            ], $serviceIds);
        } catch (InvalidInput) {
            return Json::write($response, ['ok' => false, 'message' => self::INVALID], 400);
        } catch (AdminException $exception) {
            return Json::write($response, ['ok' => false, 'message' => match ($exception->reason) {
                'service-not-bookable' => 'Chaque soin coché doit être visible sur le site et réservable en ligne. Vérifiez la liste, puis enregistrez à nouveau.',
                AdminException::NOT_FOUND => self::GONE,
                default => 'Cochez au moins un soin utilisable avec ce forfait.',
            }], 400);
        }

        return Json::write($response, ['ok' => true, 'id' => $id]);
    }

    /** @param array<string, string> $args */
    public function archivePackage(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        return $this->simple($response, fn () => AdminPackageOffers::setArchived($this->services->pdo(), $args['id'] ?? '', Input::from($request)->bool('archived')));
    }

    /** @param array<string, string> $args */
    public function movePackage(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        return $this->simple($response, fn () => AdminPackageOffers::move($this->services->pdo(), $args['id'] ?? '', self::direction($request)));
    }

    /** @param array<string, string> $args */
    public function uploadPackageImage(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        return $this->upload($request, $response, 'packages', fn (string $url): ?string => AdminPackageOffers::setImage($this->services->pdo(), $args['id'] ?? '', $url), $args['id'] ?? '', false);
    }

    /** @param array<string, string> $args */
    public function removePackageImage(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        return $this->remove($response, fn (): ?string => AdminPackageOffers::setImage($this->services->pdo(), $args['id'] ?? '', null));
    }

    /** @param callable(): void $action */
    private function simple(ResponseInterface $response, callable $action): ResponseInterface
    {
        try {
            $action();
        } catch (InvalidInput) {
            return Json::write($response, ['ok' => false, 'message' => self::INVALID], 400);
        } catch (AdminException $exception) {
            return Json::write($response, ['ok' => false, 'message' => self::GONE], $exception->reason === AdminException::NOT_FOUND ? 404 : 400);
        }

        return Json::write($response, ['ok' => true]);
    }

    /**
     * Le fichier est d'abord écrit, puis nommé en base ; l'ancien n'est effacé
     * qu'ensuite, et seulement s'il ne sert plus ailleurs.
     *
     * @param callable(string): ?string $assign
     */
    private function upload(ServerRequestInterface $request, ResponseInterface $response, string $folder, callable $assign, string $id, bool $pdf): ResponseInterface
    {
        $file = $request->getUploadedFiles()['file'] ?? null;
        $media = $this->services->media();
        try {
            if (!$file instanceof UploadedFileInterface || $file->getError() !== UPLOAD_ERR_OK) {
                throw new MediaException($pdf ? MediaException::INVALID_PDF : MediaException::INVALID_IMAGE);
            }
            $path = $file->getStream()->getMetadata('uri');
            if (!is_string($path)) {
                throw new MediaException(MediaException::WRITE_FAILED);
            }
            $name = $this->fileName($folder, $id);
            $url = $pdf
                ? $media->storePdf($path, (int) $file->getSize(), $folder, $name)
                : $media->storeImage($path, (int) $file->getSize(), $folder, $name);
        } catch (MediaException $exception) {
            return Json::write($response, ['ok' => false, 'message' => self::FILE_ERRORS[$exception->reason] ?? self::FILE_ERRORS[MediaException::WRITE_FAILED]], 400);
        }
        try {
            $previous = $assign($url);
        } catch (AdminException) {
            $media->delete($url);

            return Json::write($response, ['ok' => false, 'message' => self::GONE], 404);
        }
        if ($previous !== null && $previous !== $url) {
            $this->forget($previous);
        }

        return Json::write($response, ['ok' => true, 'url' => $url]);
    }

    /** @param callable(): ?string $clear */
    private function remove(ResponseInterface $response, callable $clear): ResponseInterface
    {
        try {
            $previous = $clear();
        } catch (AdminException) {
            return Json::write($response, ['ok' => false, 'message' => self::GONE], 404);
        }
        if ($previous !== null) {
            $this->forget($previous);
        }

        return Json::write($response, ['ok' => true]);
    }

    /** Efface un fichier que plus aucune fiche ne nomme ; une adresse Blob importée reste où elle est. */
    private function forget(string $url): void
    {
        if (MediaStore::owns($url) && !AdminCatalog::isReferenced($this->services->pdo(), $url)) {
            $this->services->media()->delete($url);
        }
    }

    /** Le nom du soin ou du forfait, pour un fichier lisible. */
    private function fileName(string $folder, string $id): string
    {
        $table = $folder === 'packages' ? 'package' : 'service';
        $rows = Sql::rows($this->services->pdo(), "SELECT slug FROM {$table} WHERE id = ?", [$id]);
        $slug = $rows[0]['slug'] ?? null;

        return is_string($slug) ? $slug : $folder;
    }

    /** @return array<string, scalar|null> */
    private static function serviceValues(Input $input): array
    {
        $realdeals = $input->optionalString('realdealsValidUntil', 10);
        if ($realdeals !== null && !LocalTime::isDateKey($realdeals)) {
            throw new InvalidInput('realdealsValidUntil');
        }
        $values = [
            'categoryId' => $input->string('categoryId', 191),
            'name' => $input->string('name', 150),
            'description' => $input->optionalString('description', 10_000),
            'durationMinutes' => self::bounded($input->int('durationMinutes'), 1, 720),
            'preparationMinutes' => self::bounded($input->int('preparationMinutes'), 0, 240),
            'cleanupMinutes' => self::bounded($input->int('cleanupMinutes'), 0, 240),
            'priceCents' => self::bounded($input->int('priceCents'), 0, 10_000_000),
            'priceNote' => $input->optionalString('priceNote', 500),
            'realdealsValidUntil' => $realdeals,
            'color' => self::color($input),
            'isBookable' => $input->bool('isBookable') ? 1 : 0,
            'isVisible' => $input->bool('isVisible') ? 1 : 0,
            'imageDisplayMode' => $input->bool('showFullImage') ? 'CONTAIN' : 'COVER',
        ];
        foreach (['preparationAdvice', 'contraindications', 'expectedResults', 'aftercareAdvice'] as $field) {
            $values[$field] = $input->optionalString($field, 2000);
        }
        foreach ([1, 2, 3] as $index) {
            $values["faqQuestion{$index}"] = $input->optionalString("faqQuestion{$index}", 200);
            $values["faqAnswer{$index}"] = $input->optionalString("faqAnswer{$index}", 1000);
        }

        return $values;
    }

    private static function color(Input $input): string
    {
        $color = strtolower($input->string('color', 7));

        return preg_match('/^#[0-9a-f]{6}$/', $color) === 1 ? $color : throw new InvalidInput('color');
    }

    private static function bounded(int $value, int $min, int $max): int
    {
        return $value >= $min && $value <= $max ? $value : throw new InvalidInput('number');
    }

    private static function direction(ServerRequestInterface $request): string
    {
        $direction = Input::from($request)->string('direction', 4);

        return in_array($direction, ['up', 'down'], true) ? $direction : throw new InvalidInput('direction');
    }
}
