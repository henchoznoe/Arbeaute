<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Http;

use Arbeaute\Catalog\Publication;
use Arbeaute\Catalog\WorkflowDispatcher;
use Arbeaute\Database\Sql;

/** Groupes, prestations, forfaits proposés, fichiers envoyés et publication automatique. */
final class AdminCatalogApiTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->bookableInstitute();
        self::assertSame(204, $this->call('POST', '/api/admin/session', ['password' => 'mot-de-passe-de-test'])->getStatusCode());
    }

    public function testManagesCategoriesAndRequestsAPublication(): void
    {
        self::assertSame(0, $this->rowCount('site_publication', 'requestedAt IS NOT NULL'));

        self::assertTrue(self::at(self::json($this->call('POST', '/api/admin/service-categories', ['name' => 'Épilation & cire', 'description' => '', 'color' => '#927B59'])), 'ok'));
        $created = Sql::rows($this->pdo, "SELECT id, slug, color, sortOrder FROM service_category WHERE name = 'Épilation & cire'")[0] ?? [];
        self::assertSame(['epilation-cire', '#927b59', 1], [$created['slug'] ?? null, $created['color'] ?? null, $created['sortOrder'] ?? null]);
        $id = self::str($created, 'id');

        self::assertSame(400, $this->call('POST', "/api/admin/service-categories/{$id}", ['name' => '', 'color' => '#927b59'])->getStatusCode());
        self::assertSame(400, $this->call('POST', "/api/admin/service-categories/{$id}", ['name' => 'Cire', 'color' => 'rouge'])->getStatusCode());
        self::assertTrue(self::at(self::json($this->call('POST', "/api/admin/service-categories/{$id}", ['name' => 'Cire', 'color' => '#112233'])), 'ok'));

        self::assertTrue(self::at(self::json($this->call('POST', "/api/admin/service-categories/{$id}/move", ['direction' => 'up'])), 'ok'));
        $catalog = self::json($this->call('GET', '/api/admin/catalog'));
        self::assertSame(['Cire', 'Visage'], array_column(self::arrayAt($catalog, 'categories'), 'name'));
        self::assertSame(1, $this->rowCount('site_publication', 'requestedAt IS NOT NULL'));

        self::assertTrue(self::at(self::json($this->call('POST', "/api/admin/service-categories/{$id}/toggle")), 'ok'));
        self::assertSame(0, Sql::int($this->pdo, 'SELECT isActive FROM service_category WHERE id = ?', [$id]));
        self::assertSame(404, $this->call('POST', '/api/admin/service-categories/inconnu/toggle')->getStatusCode());
        self::assertSame(4, $this->rowCount('audit_event', "entityType = 'SERVICE_CATEGORY'"));
    }

    public function testCreatesUpdatesDuplicatesArchivesAndDeletesServices(): void
    {
        $saved = self::json($this->call('POST', '/api/admin/services', self::serviceBody(['name' => 'Soin éclat'])));
        $id = self::str($saved, 'id');
        // Le nom existe déjà : l'adresse publique reçoit un suffixe.
        self::assertSame('visage-soin-eclat', Sql::scalar($this->pdo, 'SELECT slug FROM service WHERE id = ?', [$id]));
        self::assertSame(2, Sql::int($this->pdo, "SELECT COUNT(*) FROM service WHERE categoryId = 'cat'"));

        $service = self::json($this->call('GET', "/api/admin/services/{$id}"));
        self::assertSame([12_550, 'CONTAIN', true], [self::at($service, 'service.priceCents'), self::at($service, 'service.imageDisplayMode'), self::at($service, 'service.isVisible')]);
        self::assertSame(400, $this->call('POST', "/api/admin/services/{$id}", self::serviceBody(['durationMinutes' => 0]))->getStatusCode());
        self::assertSame(400, $this->call('POST', "/api/admin/services/{$id}", self::serviceBody(['realdealsValidUntil' => '2026-02-31']))->getStatusCode());
        self::assertSame(400, $this->call('POST', "/api/admin/services/{$id}", self::serviceBody(['categoryId' => 'inconnu']))->getStatusCode());
        self::assertTrue(self::at(self::json($this->call('POST', "/api/admin/services/{$id}", self::serviceBody(['name' => 'Soin éclat intense', 'isVisible' => false]))), 'ok'));
        self::assertSame(0, Sql::int($this->pdo, 'SELECT isVisible FROM service WHERE id = ?', [$id]));

        $copy = self::str(self::json($this->call('POST', "/api/admin/services/{$id}/duplicate")), 'id');
        self::assertSame('Soin éclat intense — copie', Sql::scalar($this->pdo, 'SELECT name FROM service WHERE id = ?', [$copy]));

        self::assertTrue(self::at(self::json($this->call('POST', "/api/admin/services/{$copy}/archive")), 'ok'));
        self::assertSame(1, Sql::int($this->pdo, 'SELECT isArchived FROM service WHERE id = ?', [$copy]));
        self::assertTrue(self::at(self::json($this->call('POST', "/api/admin/services/{$copy}/move", ['direction' => 'up'])), 'ok'));
        self::assertSame(400, $this->call('POST', "/api/admin/services/{$copy}/move", ['direction' => 'gauche'])->getStatusCode());

        self::assertSame('Prestation supprimée.', self::at(self::json($this->call('DELETE', "/api/admin/services/{$copy}")), 'message'));
        // Un soin déjà réservé ne se supprime pas : il se met de côté.
        $this->appointment('rdv', '2026-08-10 06:00:00.000', '2026-08-10 06:30:00.000');
        $refused = $this->call('DELETE', '/api/admin/services/svc');
        self::assertSame(409, $refused->getStatusCode());
        self::assertStringContainsString('Archivez-la', self::str(self::json($refused), 'message'));
        self::assertSame(1, $this->rowCount('service', "id = 'svc'"));
    }

    public function testStoresAPhotoInFourWidthsAndCleansUpTheReplacedOne(): void
    {
        $photo = $this->jpeg(2000, 1000);
        $first = self::json($this->upload('/api/admin/services/svc/image', $photo, 'image/jpeg'));
        $url = self::str($first, 'url');
        self::assertMatchesRegularExpression('#^/media/uploads/services/svc-[0-9a-f]{16}\.webp$#', $url);
        $file = $this->mediaRoot . substr($url, strlen('/media/uploads'));
        self::assertSame([1600, 800], array_slice(getimagesize($file) ?: [], 0, 2));
        self::assertSame(384, (getimagesize(substr($file, 0, -5) . '-384.webp') ?: [0])[0]);
        self::assertFileExists(substr($file, 0, -5) . '-1080.webp');
        self::assertSame($url, Sql::scalar($this->pdo, "SELECT imageUrl FROM service WHERE id = 'svc'"));

        // Une copie partage la photo : remplacer celle du soin d'origine la garde.
        $copy = self::str(self::json($this->call('POST', '/api/admin/services/svc/duplicate')), 'id');
        $second = self::str(self::json($this->upload('/api/admin/services/svc/image', $photo, 'image/jpeg')), 'url');
        self::assertNotSame($url, $second);
        self::assertFileExists($file);
        self::assertTrue(self::at(self::json($this->call('DELETE', "/api/admin/services/{$copy}/image")), 'ok'));
        self::assertFileDoesNotExist($file);
        self::assertFileDoesNotExist(substr($file, 0, -5) . '-828.webp');

        $text = tempnam(sys_get_temp_dir(), 'texte');
        self::assertIsString($text);
        file_put_contents($text, 'pas une image');
        $refused = $this->upload('/api/admin/services/svc/image', $text, 'image/jpeg');
        self::assertSame(400, $refused->getStatusCode());
        self::assertStringContainsString('JPEG, PNG ou WebP', self::str(self::json($refused), 'message'));
        self::assertSame(404, $this->upload('/api/admin/services/inconnu/image', $photo, 'image/jpeg')->getStatusCode());
        self::assertSame(1, count(glob($this->mediaRoot . '/services/*.webp') ?: []) / 4);
    }

    public function testAcceptsOnlyARealPdfAsConsentForm(): void
    {
        $pdf = tempnam(sys_get_temp_dir(), 'pdf');
        self::assertIsString($pdf);
        file_put_contents($pdf, "%PDF-1.4\n%fin\n");
        $url = self::str(self::json($this->upload('/api/admin/services/svc/consent-form', $pdf, 'application/pdf')), 'url');
        self::assertMatchesRegularExpression('#^/media/uploads/consent/svc-[0-9a-f]{16}\.pdf$#', $url);
        self::assertSame($url, Sql::scalar($this->pdo, "SELECT consentFormUrl FROM service WHERE id = 'svc'"));

        $photo = $this->jpeg(100, 100);
        self::assertSame(400, $this->upload('/api/admin/services/svc/consent-form', $photo, 'application/pdf')->getStatusCode());

        self::assertTrue(self::at(self::json($this->call('DELETE', '/api/admin/services/svc/consent-form')), 'ok'));
        self::assertFileDoesNotExist($this->mediaRoot . substr($url, strlen('/media/uploads')));
        self::assertNull(Sql::rows($this->pdo, "SELECT consentFormUrl FROM service WHERE id = 'svc'")[0]['consentFormUrl'] ?? null);
    }

    public function testManagesPackageOffersWithBookableServicesOnly(): void
    {
        $this->service('masque', ['categoryId' => 'cat', 'isVisible' => 0]);
        $body = ['name' => 'Cure éclat', 'description' => 'Cinq séances', 'priceCents' => 40_000, 'sessionCount' => 5, 'validityMonths' => 12, 'isVisible' => true, 'serviceIds' => ['svc']];

        self::assertSame(400, $this->call('POST', '/api/admin/packages', ['serviceIds' => ['svc', 'masque']] + $body)->getStatusCode());
        self::assertSame(400, $this->call('POST', '/api/admin/packages', ['serviceIds' => []] + $body)->getStatusCode());
        self::assertSame(['svc'], array_column(self::arrayAt(self::json($this->call('GET', '/api/admin/package-form')), 'services'), 'id'));

        $id = self::str(self::json($this->call('POST', '/api/admin/packages', $body)), 'id');
        self::assertTrue(self::at(self::json($this->call('POST', "/api/admin/packages/{$id}", ['priceCents' => 38_000] + $body)), 'ok'));
        $detail = self::json($this->call('GET', "/api/admin/packages/{$id}"));
        self::assertSame([38_000, ['svc']], [self::at($detail, 'item.priceCents'), self::at($detail, 'item.serviceIds')]);

        self::assertTrue(self::at(self::json($this->call('POST', "/api/admin/packages/{$id}/archive", ['archived' => true])), 'ok'));
        $listed = self::json($this->call('GET', '/api/admin/packages'));
        self::assertSame([true, 0], [self::at($listed, 'packages.0.isArchived'), self::at($listed, 'packages.0.openedCount')]);

        $poster = self::str(self::json($this->upload("/api/admin/packages/{$id}/image", $this->jpeg(1408, 768), 'image/jpeg')), 'url');
        self::assertStringStartsWith('/media/uploads/packages/cure-eclat-', $poster);
        self::assertTrue(self::at(self::json($this->call('DELETE', "/api/admin/packages/{$id}/image")), 'ok'));
        self::assertSame([], glob($this->mediaRoot . '/packages/*') ?: []);
        self::assertSame(404, $this->call('GET', '/api/admin/packages/inconnu')->getStatusCode());
        self::assertSame(5, $this->rowCount('audit_event', "entityType = 'PACKAGE'"));
    }

    public function testRebuildsOnceTheFollowingNight(): void
    {
        $dispatcher = new class implements WorkflowDispatcher {
            public int $calls = 0;
            public bool $fail = false;

            public function dispatch(): void
            {
                $this->calls++;
                if ($this->fail) {
                    throw new \RuntimeException('GitHub a répondu 401');
                }
            }
        };
        // 3 h en Suisse, l'été.
        $night = new \DateTimeImmutable('2026-08-10T01:00:00Z');
        $publish = fn (?WorkflowDispatcher $with): string => Publication::dispatchIfDue($this->pdo, $with, $night);

        self::assertSame('Rien à publier.', $publish($dispatcher));
        // Les horaires habituels sont dans le pied de page : ils demandent une reconstruction.
        $this->call('POST', '/api/admin/weekly-availability', ['dayOfWeek' => 2, 'startTime' => '09:00', 'endTime' => '12:00']);
        // Moins de deux minutes : d'autres retouches peuvent suivre.
        self::assertSame('Rien à publier.', $publish($dispatcher));
        $this->ageRequest(3);
        foreach (['2026-08-10T12:00:00Z', '2026-08-09T23:59:00Z', '2026-08-10T04:00:00Z'] as $day) {
            self::assertSame('Rien avant cette nuit.', Publication::dispatchIfDue($this->pdo, $dispatcher, new \DateTimeImmutable($day)));
        }
        self::assertSame(0, $dispatcher->calls);
        self::assertStringContainsString('GITHUB_DISPATCH_TOKEN', $publish(null));

        $dispatcher->fail = true;
        self::assertStringContainsString('401', $publish($dispatcher));
        self::assertSame('GitHub a répondu 401', Sql::scalar($this->pdo, "SELECT lastError FROM site_publication WHERE id = 'default'"));
        $dispatcher->fail = false;
        self::assertSame('Mise en ligne lancée.', $publish($dispatcher));
        self::assertSame('Rien à publier.', $publish($dispatcher));
        self::assertSame(2, $dispatcher->calls);

        // Lancé la nuit d'avant et jamais arrivé : il repart.
        $this->pdo->exec("UPDATE site_publication SET requestedAt = UTC_TIMESTAMP(3) - INTERVAL 25 HOUR, dispatchedAt = UTC_TIMESTAMP(3) - INTERVAL 24 HOUR WHERE id = 'default'");
        self::assertSame('Mise en ligne lancée.', $publish($dispatcher));

        // Le build a lu le catalogue après la modification : plus rien à faire,
        // et une publication plus ancienne n'efface pas ce qui est déjà noté.
        Publication::markPublished($this->pdo, self::str(self::json($this->call('GET', '/api/public/catalog')), 'generatedAt'));
        Publication::markPublished($this->pdo, '2020-01-01 00:00:00.000');
        $this->pdo->exec("UPDATE site_publication SET dispatchedAt = UTC_TIMESTAMP(3) - INTERVAL 24 HOUR WHERE id = 'default'");
        self::assertSame('Rien à publier.', $publish($dispatcher));
    }

    /** Recule la dernière demande de `minutes`. */
    private function ageRequest(int $minutes): void
    {
        $this->pdo->exec("UPDATE site_publication SET requestedAt = requestedAt - INTERVAL {$minutes} MINUTE WHERE id = 'default'");
    }

    /**
     * @param positive-int $width
     * @param positive-int $height
     */
    private function jpeg(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        self::assertNotFalse($image);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 217, 144, 134));
        $path = sys_get_temp_dir() . '/photo-' . bin2hex(random_bytes(4)) . '.jpg';
        imagejpeg($image, $path, 85);

        return $path;
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private static function serviceBody(array $overrides = []): array
    {
        return array_merge([
            'categoryId' => 'cat',
            'name' => 'Soin',
            'description' => 'Un soin du visage.',
            'durationMinutes' => 45,
            'priceCents' => 12_550,
            'priceNote' => '',
            'realdealsValidUntil' => '',
            'color' => '#d99086',
            'isBookable' => true,
            'isVisible' => true,
            'showFullImage' => true,
        ], $overrides);
    }

    public function testARenamedCopyTakesItsOwnAddress(): void
    {
        $id = \Arbeaute\Catalog\AdminCatalog::duplicateService($this->pdo, 'svc');
        self::assertSame(1, $this->rowCount('service', "id = '{$id}' AND slug LIKE '%-copie'"));

        $values = ['name' => 'Soin lumière', 'categoryId' => 'cat', 'durationMinutes' => 30, 'priceCents' => 9000, 'isBookable' => 1, 'isVisible' => 1, 'imageDisplayMode' => 'COVER', 'color' => '#927b59'];
        \Arbeaute\Catalog\AdminCatalog::saveService($this->pdo, $id, $values);
        self::assertSame(1, $this->rowCount('service', "slug = 'visage-soin-lumiere'"));
        // Ensuite, l'adresse ne bouge plus : Google la connaît.
        \Arbeaute\Catalog\AdminCatalog::saveService($this->pdo, $id, [...$values, 'name' => 'Soin soleil']);
        self::assertSame(1, $this->rowCount('service', "slug = 'visage-soin-lumiere' AND name = 'Soin soleil'"));

        // « Visage » est l'adresse de la famille : le soin en prend une autre.
        self::assertSame('visage-2', \Arbeaute\Catalog\AdminCatalog::uniqueSlug($this->pdo, 'service', 'Visage', 'prestation'));
    }
}
