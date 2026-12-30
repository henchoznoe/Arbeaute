<?php

declare(strict_types=1);

namespace Arbeaute\Http\Middleware;

use Arbeaute\Http\Json;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Exception\HttpException;
use Throwable;

/**
 * Toutes les erreurs ressortent en JSON avec un message lisible par une
 * cliente ; le détail technique ne part que dans le journal du serveur.
 */
final readonly class JsonErrorHandler
{
    public function __construct(private ResponseFactoryInterface $responses)
    {
    }

    public function __invoke(ServerRequestInterface $request, Throwable $exception): ResponseInterface
    {
        if ($exception instanceof HttpException) {
            $status = $exception->getCode();
            $message = match ($status) {
                404 => 'Cette adresse n’existe pas.',
                405 => 'Cette action n’est pas possible ici.',
                default => 'La demande n’a pas pu être traitée.',
            };
        } else {
            error_log('api.internal_error: ' . $exception::class . ': ' . $exception->getMessage());
            $status = 500;
            $message = 'Un problème technique est survenu. Merci de réessayer dans un instant.';
        }

        return Json::write($this->responses->createResponse(), ['ok' => false, 'message' => $message], $status);
    }
}
