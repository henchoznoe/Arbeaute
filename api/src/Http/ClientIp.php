<?php

declare(strict_types=1);

namespace Arbeaute\Http;

use Psr\Http\Message\ServerRequestInterface;

/**
 * L'adresse IP vue par le serveur. `X-Forwarded-For` n'est pas lu : sur un
 * hébergement sans proxy de confiance, n'importe qui peut l'écrire et
 * contourner ainsi la limite de tentatives.
 */
final class ClientIp
{
    public static function of(ServerRequestInterface $request): string
    {
        $address = $request->getServerParams()['REMOTE_ADDR'] ?? null;

        return is_string($address) && $address !== '' ? $address : 'unknown';
    }
}
