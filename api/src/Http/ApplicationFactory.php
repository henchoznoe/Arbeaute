<?php

declare(strict_types=1);

namespace Arbeaute\Http;

use Arbeaute\Http\Action\HealthAction;
use Arbeaute\Http\Controller\AdminAgendaController;
use Arbeaute\Http\Controller\AdminCatalogController;
use Arbeaute\Http\Controller\AdminController;
use Arbeaute\Http\Controller\AdminCustomersController;
use Arbeaute\Http\Controller\AdminDataController;
use Arbeaute\Http\Controller\AdminDayController;
use Arbeaute\Http\Controller\AdminSettingsController;
use Arbeaute\Http\Controller\BookingController;
use Arbeaute\Http\Controller\CustomerController;
use Arbeaute\Http\Controller\PublicController;
use Arbeaute\Http\Controller\SiteVisitController;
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
        $agenda = new AdminAgendaController($services);
        $settings = new AdminSettingsController($services);
        $customers = new AdminCustomersController($services);
        $catalog = new AdminCatalogController($services);
        $data = new AdminDataController($services);
        $day = new AdminDayController($services);
        $visits = new SiteVisitController($services);

        $app->get('/mes-rendez-vous/connexion', $customer->signInFromLink(...));
        // Hors de `/api` aussi : des adresses publiques, confiées par `.htaccess`.
        $app->get('/sitemap.xml', $public->sitemap(...));
        $app->get('/prestations/{slug}', $public->treatment(...));

        $app->group('/api', static function (RouteCollectorProxy $api) use ($app, $services, $public, $booking, $customer, $admin, $agenda, $settings, $customers, $catalog, $data, $day, $visits): void {
            $api->get('/health', new HealthAction($services->config));

            $api->get('/public/catalog', $public->catalog(...));
            $api->get('/availability', $public->availability(...));
            $api->get('/availability/next', $public->nextSlot(...));
            $api->post('/visits', $visits->record(...));
            $api->post('/customers/lookup', $public->lookupCustomer(...));

            $api->post('/bookings', $booking->book(...));
            $api->post('/late-requests', $booking->lateRequest(...));
            $api->post('/package-purchases', $booking->purchasePackage(...));

            $api->post('/session/code', $customer->sendCode(...));
            $api->post('/session', $customer->signIn(...));
            $api->delete('/session', $customer->signOut(...));
            $api->get('/me', $customer->dashboard(...));
            $api->post('/me/profile', $customer->saveProfile(...));
            $api->post('/me/email', $customer->requestNewEmail(...));
            $api->post('/me/email/confirm', $customer->confirmNewEmail(...));
            $api->get('/me/data', $customer->downloadData(...));
            $api->get('/me/packages', $customer->bookablePackages(...));
            $api->post('/me/package-sessions', $customer->bookPackageSession(...));
            $api->get('/me/appointments/{id}/availability', $customer->moveAvailability(...));
            $api->get('/me/appointments/{id}/next', $customer->moveNextSlot(...));
            $api->post('/me/appointments/{id}/move', $customer->move(...));
            $api->post('/me/appointments/{id}/cancel', $customer->cancel(...));
            $api->post('/me/late-requests/{id}/withdraw', $customer->withdrawRequest(...));

            $api->post('/admin/session', $admin->signIn(...));
            // Hors du groupe : la session est vérifiée par l'action, qui redirige.
            $api->get('/admin/exports/{type}', $data->export(...));
            $api->delete('/admin/session', $admin->signOut(...));
            $api->group('/admin', static function (RouteCollectorProxy $group) use ($admin, $agenda, $settings, $customers, $catalog, $data, $day, $visits): void {
                $group->get('/session', $admin->session(...));
                $group->get('/agenda', $admin->agenda(...));
                $group->get('/report', $admin->report(...));
                $group->get('/visits', $visits->report(...));
                $group->get('/day', $day->day(...));
                $group->post('/day', $day->notify(...));
                $group->get('/appointments/{id}', $admin->appointment(...));
                $group->post('/appointments/{id}/status', $admin->changeStatus(...));
                $group->post('/appointments/{id}/realdeals', $admin->setRealdeals(...));
                $group->post('/appointments/{id}/price', $admin->setPrice(...));
                $group->get('/appointment-form', $agenda->newForm(...));
                $group->get('/free-hours', $agenda->freeHours(...));
                $group->post('/appointments', $agenda->create(...));
                $group->post('/appointments/{id}', $agenda->update(...));
                $group->post('/appointments/{id}/cancel', $agenda->cancel(...));
                $group->get('/appointments/{id}/reschedule', $agenda->rescheduleOptions(...));
                $group->post('/appointments/{id}/move', $agenda->move(...));
                $group->post('/appointment-series/preview', $agenda->previewSeries(...));
                $group->post('/appointment-series', $agenda->createSeries(...));
                $group->get('/conflicts', $agenda->conflicts(...));
                $group->get('/late-requests', $agenda->lateRequests(...));
                $group->post('/late-requests/{id}/accept', $agenda->acceptRequest(...));
                $group->post('/late-requests/{id}/decline', $agenda->declineRequest(...));
                $group->get('/availability', $settings->availability(...));
                $group->post('/weekly-availability', $settings->addWeekly(...));
                $group->delete('/weekly-availability/{id}', $settings->removeWeekly(...));
                $group->post('/availability-exceptions', $settings->addException(...));
                $group->delete('/availability-exception-groups/{groupId}', $settings->removeExceptionGroup(...));
                $group->get('/settings/agenda', $settings->agendaSettings(...));
                $group->post('/settings/agenda', $settings->saveAgendaSettings(...));
                $group->get('/settings/booking', $settings->bookingSettings(...));
                $group->post('/settings/booking', $settings->saveBookingSettings(...));
                $group->get('/search/customers', $customers->searchCustomers(...));
                $group->get('/recontact', $customers->toRecontact(...));
                $group->post('/customers/{id}/recontacted', $customers->markRecontacted(...));
                $group->post('/customers/{id}/merge', $customers->merge(...));
                $group->get('/customers/{id}', $customers->profile(...));
                $group->post('/customers/{id}', $customers->saveProfile(...));
                $group->post('/customers/{id}/packages', $customers->openPackage(...));
                $group->get('/customer-packages/{id}', $customers->customerPackage(...));
                $group->post('/customer-packages/{id}/installments', $customers->setInstallments(...));
                $group->post('/customer-packages/{id}/extend', $customers->extend(...));
                $group->post('/customer-packages/{id}/cancel', $customers->cancelPackage(...));
                $group->post('/customer-packages/{id}/attach', $customers->attach(...));
                $group->post('/package-sessions/{id}/decision', $customers->decide(...));
                $group->post('/package-sessions/{id}/detach', $customers->detach(...));
                $group->get('/package-credits', $customers->credits(...));
                $group->get('/activity', $data->activity(...));
                $group->get('/emails', $data->emails(...));
                $group->post('/emails/{id}/resend', $data->resendEmail(...));
                $group->post('/anonymization/preview', $data->previewAnonymization(...));
                $group->post('/anonymization', $data->anonymize(...));
                $group->get('/catalog', $catalog->catalog(...));
                $group->post('/service-categories', $catalog->saveCategory(...));
                $group->post('/service-categories/{id}', $catalog->saveCategory(...));
                $group->post('/service-categories/{id}/toggle', $catalog->toggleCategory(...));
                $group->post('/service-categories/{id}/move', $catalog->moveCategory(...));
                $group->get('/service-form', $catalog->serviceForm(...));
                $group->post('/services', $catalog->saveService(...));
                $group->get('/services/{id}', $catalog->service(...));
                $group->post('/services/{id}', $catalog->saveService(...));
                $group->delete('/services/{id}', $catalog->deleteService(...));
                $group->post('/services/{id}/duplicate', $catalog->duplicateService(...));
                $group->post('/services/{id}/archive', $catalog->toggleServiceArchive(...));
                $group->post('/services/{id}/move', $catalog->moveService(...));
                $group->post('/services/{id}/image', $catalog->uploadServiceImage(...));
                $group->delete('/services/{id}/image', $catalog->removeServiceImage(...));
                $group->post('/services/{id}/consent-form', $catalog->uploadConsentForm(...));
                $group->delete('/services/{id}/consent-form', $catalog->removeConsentForm(...));
                $group->get('/packages', $catalog->packages(...));
                $group->get('/package-form', $catalog->packageForm(...));
                $group->post('/packages', $catalog->savePackage(...));
                $group->get('/packages/{id}', $catalog->package(...));
                $group->post('/packages/{id}', $catalog->savePackage(...));
                $group->post('/packages/{id}/archive', $catalog->archivePackage(...));
                $group->post('/packages/{id}/move', $catalog->movePackage(...));
                $group->post('/packages/{id}/image', $catalog->uploadPackageImage(...));
                $group->delete('/packages/{id}/image', $catalog->removePackageImage(...));
            })->add(new AdminOnly($app->getResponseFactory(), $services->sessions()));
        })->add(new SameOrigin($app->getResponseFactory(), self::WRONG_ORIGIN));

        // L'API ne reçoit jamais de XML : l'analyser n'ouvrirait que des failles
        // (épuisement mémoire). `application/xml` couvre aussi les types en `+xml`.
        $ignored = static fn (): null => null;
        $app->addBodyParsingMiddleware(['application/xml' => $ignored, 'text/xml' => $ignored]);
        $app->addRoutingMiddleware();
        $app->add(new SecurityHeaders());
        $app->addErrorMiddleware(!$services->config->isProduction(), true, true)
            ->setDefaultErrorHandler(new JsonErrorHandler($app->getResponseFactory()));

        return $app;
    }
}
