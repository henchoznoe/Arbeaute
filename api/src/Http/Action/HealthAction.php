<?php

declare(strict_types=1);

namespace Arbeaute\Http\Action;

use Arbeaute\Config;
use Arbeaute\Http\Json;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Répond au contrôle qui suit chaque déploiement : la version publiée
 * permet de vérifier que le serveur sert bien la release attendue.
 */
final readonly class HealthAction
{
    public function __construct(private Config $config)
    {
    }

    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return Json::write($response, ['status' => 'ok', 'version' => $this->config->version]);
    }
}
