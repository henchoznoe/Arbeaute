<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Http;

use Arbeaute\Config;
use Arbeaute\Http\ApplicationFactory;
use Arbeaute\Http\Services;
use Arbeaute\Notifications\SilentNotifier;
use Arbeaute\Support\SystemClock;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;

final class HealthTest extends TestCase
{
    private function request(string $method, string $path): \Psr\Http\Message\ResponseInterface
    {
        $services = new Services(new Config('test', 'http://localhost', '1.2.3'), static fn (): never => throw new \LogicException('Pas de base pour la santé.'), new SystemClock(), new SilentNotifier());
        $app = ApplicationFactory::create($services);

        return $app->handle((new ServerRequestFactory())->createServerRequest($method, $path));
    }

    public function testHealthReportsTheDeployedVersion(): void
    {
        $response = $this->request('GET', '/api/health');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame(['status' => 'ok', 'version' => '1.2.3'], json_decode((string) $response->getBody(), true));
    }

    public function testUnknownRouteIsAJson404(): void
    {
        $response = $this->request('GET', '/api/inconnue');

        self::assertSame(404, $response->getStatusCode());
        self::assertStringStartsWith('application/json', $response->getHeaderLine('Content-Type'));
    }

    /** Les écrans affichent `message` : sans lui, une panne laisse un cadre vide. */
    public function testAnyErrorCarriesAMessageForTheScreen(): void
    {
        $log = ini_set('error_log', '/dev/null');
        try {
            // Le catalogue lit la base, qui lève ici une erreur.
            foreach (['/api/public/catalog' => 500, '/api/inconnue' => 404] as $path => $status) {
                $response = $this->request('GET', $path);
                $json = json_decode((string) $response->getBody(), true);

                self::assertSame($status, $response->getStatusCode());
                self::assertIsArray($json);
                self::assertFalse($json['ok'] ?? null);
                self::assertIsString($json['message'] ?? null);
                self::assertNotSame('', $json['message']);
                self::assertStringNotContainsString('Pas de base', $json['message']);
            }
        } finally {
            ini_set('error_log', (string) $log);
        }
    }

    public function testWrongMethodIsA405(): void
    {
        self::assertSame(405, $this->request('POST', '/api/health')->getStatusCode());
    }

    /** Le déploiement pose `deployment-version.txt` à la racine web. */
    public function testReadsTheReleaseWrittenByTheDeployment(): void
    {
        $root = sys_get_temp_dir() . '/arbeaute-' . bin2hex(random_bytes(4));
        mkdir($root);
        self::assertSame('dev', Config::publishedRelease($root));
        file_put_contents("{$root}/deployment-version.txt", "abc1234-42-1\n");
        self::assertSame('abc1234-42-1', Config::publishedRelease($root));
        unlink("{$root}/deployment-version.txt");
        rmdir($root);
    }
}
