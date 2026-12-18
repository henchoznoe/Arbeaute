<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Http;

use Arbeaute\Config;
use Arbeaute\Http\ApplicationFactory;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;

final class HealthTest extends TestCase
{
    private function request(string $method, string $path): \Psr\Http\Message\ResponseInterface
    {
        $app = ApplicationFactory::create(new Config('test', 'http://localhost', '1.2.3'));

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

    public function testWrongMethodIsA405(): void
    {
        self::assertSame(405, $this->request('POST', '/api/health')->getStatusCode());
    }
}
