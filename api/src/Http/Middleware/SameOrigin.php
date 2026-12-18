<?php

declare(strict_types=1);

namespace Arbeaute\Http\Middleware;

use Arbeaute\Http\Json;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Défense CSRF, comme `hasSameOrigin()` : toute écriture doit venir d'une page
 * du site lui-même. L'en-tête `Origin` est exigé et doit désigner l'hôte qui
 * reçoit la requête ; le cookie `SameSite=Lax` fait le reste.
 */
final readonly class SameOrigin implements MiddlewareInterface
{
    public function __construct(private ResponseFactoryInterface $responses, private string $message)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (in_array($request->getMethod(), ['GET', 'HEAD', 'OPTIONS'], true) || self::isSameOrigin($request)) {
            return $handler->handle($request);
        }

        return Json::write($this->responses->createResponse(), ['ok' => false, 'message' => $this->message], 403);
    }

    public static function isSameOrigin(ServerRequestInterface $request): bool
    {
        $origin = $request->getHeaderLine('Origin');
        $host = $request->getHeaderLine('Host');
        if ($origin === '' || $host === '') {
            return false;
        }
        $parts = parse_url($origin);
        if (!is_array($parts) || !isset($parts['host'])) {
            return false;
        }
        $originHost = $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');

        return strcasecmp($originHost, $host) === 0;
    }
}
