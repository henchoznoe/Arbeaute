<?php

declare(strict_types=1);

namespace Arbeaute\Http\Controller;

use Arbeaute\Admin\AdminAvailability;
use Arbeaute\Admin\AdminException;
use Arbeaute\Admin\AdminSettings;
use Arbeaute\Http\Input;
use Arbeaute\Http\InvalidInput;
use Arbeaute\Http\Json;
use Arbeaute\Http\Services;
use Arbeaute\Reservation\BookingSettings;
use Arbeaute\Reservation\LocalTime;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Les horaires (semaine habituelle, jours particuliers) et les réglages de
 * l'agenda et de la réservation.
 *
 * Les heures d'ouverture figurent aussi dans les pages publiques prérendues
 * (pied de page, JSON-LD) : elles y seront mises à jour par la publication
 * automatique (phase 5e). Les créneaux, eux, sont toujours calculés en direct.
 */
final readonly class AdminSettingsController
{
    private const string TIME = '/^([01]\d|2[0-3]):([0-5]\d)$/';

    public function __construct(private Services $services)
    {
    }

    public function availability(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $pdo = $this->services->pdo();
        $now = $this->services->clock->now();
        $month = $request->getQueryParams()['month'] ?? null;
        $monthKey = AdminAvailability::monthKey(is_string($month) ? $month : null, $now);
        $first = $monthKey . '-01';

        return Json::write($response, [
            'ok' => true,
            'today' => LocalTime::localDateKey($now),
            'monthKey' => $monthKey,
            'weekly' => AdminAvailability::weekly($pdo),
            // La grille couvre six semaines au plus autour du mois.
            'exceptions' => AdminAvailability::exceptionsAround($pdo, LocalTime::addLocalDays($first, -7), LocalTime::addLocalDays($first, 42)),
            'upcoming' => AdminAvailability::upcomingVisits($pdo, $now),
        ]);
    }

    public function addWeekly(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        try {
            $input = Input::from($request);
            $start = self::minute($input->string('startTime', 5));
            $end = self::minute($input->string('endTime', 5));
            AdminAvailability::addWeekly($this->services->pdo(), $input->int('dayOfWeek'), $start ?? -1, $end ?? -1);
        } catch (InvalidInput) {
            return Json::write($response, ['ok' => false, 'error' => 'invalid-range'], 400);
        } catch (AdminException $exception) {
            return Json::write($response, ['ok' => false, 'error' => $exception->reason], 409);
        }

        return Json::write($response, ['ok' => true]);
    }

    /** @param array<string, string> $args */
    public function removeWeekly(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        try {
            AdminAvailability::removeWeekly($this->services->pdo(), $args['id'] ?? '');
        } catch (AdminException) {
            // Déjà supprimé : l'écran rafraîchi montre l'état réel.
        }

        return Json::write($response, ['ok' => true]);
    }

    public function addException(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        try {
            $input = Input::from($request);
            $startTime = $input->optionalString('startTime', 5);
            $endTime = $input->optionalString('endTime', 5);
            $copyDay = $input->optionalString('copyDayOfWeek', 1);
            $count = AdminAvailability::addExceptionGroup($this->services->pdo(), [
                'type' => $input->string('type', 16),
                'date' => $input->string('date', 10),
                'endDate' => $input->optionalString('endDate', 10),
                'startMinute' => $startTime === null ? null : (self::minute($startTime) ?? throw new AdminException('invalid-exception')),
                'endMinute' => $endTime === null ? null : (self::minute($endTime) ?? throw new AdminException('invalid-exception')),
                'label' => $input->optionalString('label', 120),
                'shortcut' => $input->optionalString('shortcut', 16) ?? 'CUSTOM',
                'copyDayOfWeek' => $copyDay === null ? null : (preg_match('/^[0-6]$/', $copyDay) === 1 ? (int) $copyDay : throw new AdminException('invalid-exception')),
            ]);
        } catch (InvalidInput) {
            return Json::write($response, ['ok' => false, 'error' => 'invalid-exception'], 400);
        } catch (AdminException $exception) {
            return Json::write($response, ['ok' => false, 'error' => $exception->reason], 409);
        }

        return Json::write($response, ['ok' => true, 'count' => $count]);
    }

    /** @param array<string, string> $args */
    public function removeExceptionGroup(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        try {
            AdminAvailability::removeExceptionGroup($this->services->pdo(), $args['groupId'] ?? '');
        } catch (AdminException) {
            return Json::write($response, ['ok' => false, 'message' => 'Cette période a déjà été supprimée. Rafraîchissez la page pour voir l’état actuel.'], 409);
        }

        return Json::write($response, ['ok' => true, 'message' => 'C’est supprimé.']);
    }

    public function agendaSettings(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return Json::write($response, ['ok' => true, 'visibleDays' => AdminSettings::visibleDays($this->services->pdo())]);
    }

    public function saveAgendaSettings(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $body = $request->getParsedBody();
        $days = is_array($body) && is_array($body['visibleDays'] ?? null) ? array_values($body['visibleDays']) : [];
        try {
            AdminSettings::saveVisibleDays($this->services->pdo(), $days);
        } catch (AdminException) {
            return Json::write($response, ['ok' => false, 'error' => 'invalid'], 400);
        }

        return Json::write($response, ['ok' => true]);
    }

    public function bookingSettings(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return Json::write($response, ['ok' => true, 'settings' => AdminSettings::bookingValues(BookingSettings::load($this->services->pdo()))]);
    }

    public function saveBookingSettings(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        try {
            $input = Input::from($request);
            AdminSettings::saveBookingSettings($this->services->pdo(), new BookingSettings(
                $input->int('minBookingNoticeHours'),
                $input->int('bookingHorizonMonths'),
                $input->int('slotIntervalMinutes'),
                $input->bool('lateRequestsEnabled'),
                $input->int('lateRequestFloorHours'),
            ));
        } catch (InvalidInput | AdminException) {
            return Json::write($response, ['ok' => false, 'error' => 'invalid'], 400);
        }

        return Json::write($response, ['ok' => true]);
    }

    private static function minute(string $time): ?int
    {
        return preg_match(self::TIME, $time, $match) === 1 ? (int) $match[1] * 60 + (int) $match[2] : null;
    }
}
