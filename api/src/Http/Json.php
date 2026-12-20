<?php

declare(strict_types=1);

namespace Arbeaute\Http;

use Psr\Http\Message\ResponseInterface;

final class Json
{
    /** @param array<string, mixed> $payload */
    public static function write(ResponseInterface $response, array $payload, int $status = 200): ResponseInterface
    {
        $response->getBody()->write(
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        );

        return $response
            ->withStatus($status)
            ->withHeader('Content-Type', 'application/json; charset=utf-8');
    }
}
