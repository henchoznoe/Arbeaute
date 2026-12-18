<?php

declare(strict_types=1);

namespace Arbeaute\Http;

use Arbeaute\Config;
use Arbeaute\Http\Action\HealthAction;
use Arbeaute\Http\Middleware\JsonErrorHandler;
use Arbeaute\Http\Middleware\SecurityHeaders;
use Psr\Container\ContainerInterface;
use Slim\App;
use Slim\Factory\AppFactory;

/**
 * Point unique où l'application Slim est assemblée, pour que les tests
 * exercent exactement les mêmes routes et middlewares que la production.
 */
final class ApplicationFactory
{
    /** @return App<ContainerInterface|null> */
    public static function create(Config $config): App
    {
        $app = AppFactory::create();
        $app->setBasePath('/api');

        $app->get('/health', new HealthAction($config));

        $app->addRoutingMiddleware();
        $app->add(new SecurityHeaders());
        $app->addErrorMiddleware(!$config->isProduction(), true, true)
            ->setDefaultErrorHandler(new JsonErrorHandler($app->getResponseFactory()));

        return $app;
    }
}
