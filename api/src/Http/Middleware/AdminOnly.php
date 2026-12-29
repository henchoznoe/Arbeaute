<?php

declare(strict_types=1);

namespace Arbeaute\Http\Middleware;

use Arbeaute\Audit\Audit;
use Arbeaute\Http\Json;
use Arbeaute\Http\Messages;
use Arbeaute\Http\Session\Sessions;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Remplace `proxy.ts` : sans session d'administration, aucune route `/api/admin`
 * ne lit ni n'écrit quoi que ce soit. L'écran reçoit 401 et renvoie vers la
 * connexion.
 */
final readonly class AdminOnly implements MiddlewareInterface
{
    public function __construct(private ResponseFactoryInterface $responses, private Sessions $sessions)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $account = $this->sessions->admin($request);
        if ($account === null) {
            return Json::write($this->responses->createResponse(), ['ok' => false, 'message' => Messages::ADMIN_SESSION_EXPIRED], 401)
                ->withHeader('Cache-Control', 'no-store');
        }

        return Audit::actingAs($account, static fn (): ResponseInterface => $handler->handle($request))->withHeader('Cache-Control', 'no-store');
    }
}
