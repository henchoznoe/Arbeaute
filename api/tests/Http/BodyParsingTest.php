<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Http;

use Arbeaute\Config;
use Arbeaute\Http\ApplicationFactory;
use Arbeaute\Http\Services;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Psr7\Factory\ServerRequestFactory;

/** Une route sonde, ajoutée à l'application réelle, montre ce que les contrôleurs reçoivent. */
final class BodyParsingTest extends ApiTestCase
{
    /** @return iterable<string, array{string}> */
    public static function xmlTypes(): iterable
    {
        yield 'application/xml' => ['application/xml'];
        yield 'text/xml' => ['text/xml; charset=utf-8'];
        yield 'suffixe +xml' => ['application/soap+xml'];
    }

    #[DataProvider('xmlTypes')]
    public function testAnXmlBodyIsNeverParsed(string $type): void
    {
        self::assertNull($this->parsedBody($type, '<client><nom>Lea</nom></client>'));
    }

    public function testAJsonBodyIsStillParsed(): void
    {
        self::assertSame(['nom' => 'Lea'], $this->parsedBody('application/json', '{"nom":"Lea"}'));
    }

    private function parsedBody(string $type, string $content): mixed
    {
        $pdo = $this->pdo;
        $services = new Services(new Config('test', 'http://localhost', 'test', self::SECRET, self::SECRET, $this->passwords['arzu'], $this->passwords['noe']), static fn () => $pdo, $this->clock, $this->notifier, $this->mailer);
        $app = ApplicationFactory::create($services);
        $received = 'sonde jamais atteinte';
        $app->post('/sonde', static function (ServerRequestInterface $request, ResponseInterface $response) use (&$received): ResponseInterface {
            $received = $request->getParsedBody();

            return $response;
        });

        $request = (new ServerRequestFactory())->createServerRequest('POST', 'http://www.arbeaute-bulle.test/sonde')
            ->withHeader('Content-Type', $type);
        $request->getBody()->write($content);
        self::assertSame(200, $app->handle($request)->getStatusCode());

        return $received;
    }
}
