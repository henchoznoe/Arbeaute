<?php

declare(strict_types=1);

namespace Arbeaute\Http;

use Arbeaute\Http\Action\HealthAction;
use Arbeaute\Http\Controller\AdminController;
use Arbeaute\Http\Controller\BookingController;
use Arbeaute\Http\Controller\CustomerController;
use Arbeaute\Http\Controller\PublicController;
use Arbeaute\Http\Middleware\AdminOnly;
use Arbeaute\Http\Middleware\JsonErrorHandler;
use Arbeaute\Http\Middleware\SameOrigin;
use Arbeaute\Http\Middleware\SecurityHeaders;
use Psr\Container\ContainerInterface;
use Slim\App;
use Slim\Factory\AppFactory;
use Slim\Routing\RouteCollectorProxy;

/**
 * Point unique où l'application Slim est assemblée, pour que les tests
 * exercent exactement les mêmes routes et middlewares que la production.
 *
 * Les routes ne passent pas par `setBasePath('/api')` : le lien de connexion
 * des e-mails, `/mes-rendez-vous/connexion`, doit rester à son adresse
 * historique, hors de `/api`.
 */
final class ApplicationFactory
{
    private const string WRONG_ORIGIN = 'Cette action n’est pas partie de l’écran attendu. Rechargez la page, puis recommencez.';

    /** @return App<ContainerInterface|null> */
    public static function create(Services $services): App
    {
        $app = AppFactory::create();
        $public = new PublicController($services);
        $booking = new BookingController($services);
        $customer = new CustomerController($services);
        $admin = new AdminController($services);

        $app->get('/mes-rendez-vous/connexion', $customer->signInFromLink(...));

        $app->group('/api', static function (RouteCollectorProxy $api) use ($app, $services, $public, $booking, $customer, $admin): void {
            $api->get('/health', new HealthAction($services->config));

            $api->get('/public/catalog', $public->catalog(...));
            $api->get('/availability', $public->availability(...));
            $api->get('/availability/next', $public->nextSlot(...));
            $api->post('/customers/lookup', $public->lookupCustomer(...));

            $api->post('/bookings', $booking->book(...));
            $api->post('/late-requests', $booking->lateRequest(...));
            $api->post('/package-purchases', $booking->purchasePackage(...));

            $api->post('/session', $customer->signIn(...));
            $api->delete('/session', $customer->signOut(...));
            $api->get('/me', $customer->dashboard(...));
            $api->get('/me/packages', $customer->bookablePackages(...));
            $api->post('/me/package-sessions', $customer->bookPackageSession(...));
            $api->get('/me/appointments/{id}/availability', $customer->moveAvailability(...));
            $api->get('/me/appointments/{id}/next', $customer->moveNextSlot(...));
            $api->post('/me/appointments/{id}/move', $customer->move(...));
            $api->post('/me/appointments/{id}/cancel', $customer->cancel(...));
            $api->post('/me/late-requests/{id}/withdraw', $customer->withdrawRequest(...));

            $api->post('/admin/session', $admin->signIn(...));
            $api->delete('/admin/session', $admin->signOut(...));
            $api->group('/admin', static function (RouteCollectorProxy $group) use ($admin): void {
                $group->get('/session', $admin->session(...));
                $group->get('/agenda', $admin->agenda(...));
                $group->get('/appointments/{id}', $admin->appointment(...));
                $group->post('/appointments/{id}/status', $admin->changeStatus(...));
                $group->post('/appointments/{id}/realdeals', $admin->setRealdeals(...));
            })->add(new AdminOnly($app->getResponseFactory(), $services->sessions()));
        })->add(new SameOrigin($app->getResponseFactory(), self::WRONG_ORIGIN));

        $app->addBodyParsingMiddleware();
        $app->addRoutingMiddleware();
        $app->add(new SecurityHeaders());
        $app->addErrorMiddleware(!$services->config->isProduction(), true, true)
            ->setDefaultErrorHandler(new JsonErrorHandler($app->getResponseFactory()));

        return $app;
    }
}
