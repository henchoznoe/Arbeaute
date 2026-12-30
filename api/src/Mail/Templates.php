<?php

declare(strict_types=1);

namespace Arbeaute\Mail;

use Arbeaute\Reservation\LocalTime;
use Arbeaute\Support\Contact;
use Arbeaute\Support\French;
use DateTimeImmutable;

/**
 * Les e-mails, en texte et en HTML, dans la même composition : ce qui se
 * passe en titre, quand et quoi dans un bloc, une phrase, puis quoi faire.
 *
 * Fonctions pures, sans base ni réseau : chaque gabarit est vérifié par
 * `tests/Mail/TemplatesTest.php`. Le vocabulaire suit `docs/vocabulaire.md`.
 * Les liens visent `$site`, l'origine du site servi (production ou recette),
 * et non une adresse écrite en dur.
 *
 * @phpstan-type Mail array{subject: string, text: string, html: string}
 * @phpstan-type PackageContext array{name: string, priceCents: int, sessionCount: int, installmentCount: int, isInitialAppointment: bool}
 * @phpstan-type AppointmentMail array{
 *   customerFirstName: ?string, customerLastName: string, serviceLabel: string,
 *   startsAt: DateTimeImmutable, endsAt: DateTimeImmutable, priceCents: int, hasRealdeals: bool,
 *   previousStartsAt?: ?DateTimeImmutable, manageUrl: string, package?: ?PackageContext, consentFormUrl?: ?string
 * }
 * @phpstan-type LateRequestMail array{
 *   customerFirstName: ?string, customerLastName: string, customerPhone: string, serviceLabel: string,
 *   requestedStartsAt: DateTimeImmutable, answerBy: DateTimeImmutable, priceCents: int, hasRealdeals: bool, comment?: ?string, manageUrl: string
 * }
 * @phpstan-type WeeklyDigest array{
 *   periodLabel: string, visitCount: int, workedLabel: string, revenueCents: int,
 *   noShowCount: int, topServiceLabel: ?string, upcomingCount: int
 * }
 * @phpstan-type VisitMail array{services: non-empty-list<AppointmentMail>, price: ?string}
 * @phpstan-type Action array{label: string, url: string}
 * @phpstan-type Card array{when?: string, before?: ?string, lines: list<string>, dates?: list<string>, visits?: list<array{date: string, lines: list<string>}>, rows?: list<array{string, string}>}
 */
final class Templates
{
    public const string REALDEALS_INSTRUCTION = 'Bon Realdeals à présenter sur place';

    private const string CHANGE_RULE = 'Vous pouvez déplacer ou annuler jusqu’à 24 heures avant, sans compter le week-end. Après, la séance est due à 100 %.';

    /**
     * Couleurs écrites en dur : les variables CSS ne fonctionnent pas dans un
     * client de messagerie. Elles reprennent les jetons du site public.
     */
    private const string PLUM = '#7a2444';
    private const string INK = '#2a1420';
    private const string MUTED = '#6b5560';
    private const string POWDER = '#f1dcdf';
    private const string LINE = '#e6cdd2';
    private const string PAPER = '#fefbfb';

    /** Marcellus et Figtree n'existent pas dans les messageries. */
    private const string SERIF = "Georgia,'Times New Roman',serif";
    private const string SANS = "-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif";

    /**
     * @param AppointmentMail $data
     * @return Mail
     */
    public static function confirmation(array $data, string $site): array
    {
        $opensPackage = ($data['package']['isInitialAppointment'] ?? false) === true;

        return self::compose(
            $site,
            ($opensPackage ? 'Forfait confirmé : ' : 'Rendez-vous confirmé : ') . self::shortMoment($data['startsAt']),
            self::greeting($data),
            $opensPackage ? 'Votre forfait est confirmé' : 'Votre rendez-vous est confirmé',
            'taken',
            ['when' => self::moment($data['startsAt']), 'lines' => self::serviceLines($data)],
            [...self::consentNotes([$data]), self::CHANGE_RULE],
            [self::calendarAction($data), self::manageAction($data['manageUrl']), ...self::consentActions([$data])],
        );
    }

    /**
     * @param AppointmentMail $data
     * @return Mail
     */
    public static function rescheduled(array $data, string $site): array
    {
        return self::compose(
            $site,
            'Rendez-vous déplacé : ' . self::shortMoment($data['startsAt']),
            self::greeting($data),
            'Votre rendez-vous est déplacé',
            'taken',
            [
                'when' => self::moment($data['startsAt']),
                'before' => isset($data['previousStartsAt']) ? self::moment($data['previousStartsAt']) : null,
                'lines' => self::serviceLines($data),
            ],
            [...self::consentNotes([$data]), self::CHANGE_RULE],
            [self::calendarAction($data), self::manageAction($data['manageUrl']), ...self::consentActions([$data])],
        );
    }

    /**
     * @param AppointmentMail $data
     * @return Mail
     */
    public static function cancelled(array $data, string $site): array
    {
        return self::visitCancelled([$data], [], $site);
    }

    /**
     * Les soins annulés au même instant. S'il en reste, le message parle de
     * soins, pas du rendez-vous, et dit d'abord ce qui est gardé.
     *
     * @param non-empty-list<AppointmentMail> $cancelled
     * @param list<AppointmentMail> $kept
     * @return Mail
     */
    public static function visitCancelled(array $cancelled, array $kept, string $site, ?string $message = null): array
    {
        $first = $cancelled[0];
        $lines = count($cancelled) === 1 ? [$first['serviceLabel']] : array_map(self::timedLabel(...), $cancelled);
        // Sans accord à faire : les soins sont masculins ou féminins.
        $keptLabels = array_map(static fn (array $data): string => "{$data['serviceLabel']} à " . LocalTime::formatSlotTime($data['startsAt']), $kept);
        [$subject, $title] = match (true) {
            $kept === [] => ['Rendez-vous annulé', 'Votre rendez-vous est annulé'],
            count($cancelled) === 1 => ['Soin annulé', 'Votre soin est annulé'],
            default => ['Soins annulés', 'Vos soins sont annulés'],
        };
        $notes = [$kept === []
            ? 'Noté dans votre agenda ? Ouvrez la pièce jointe pour l’en retirer, ou effacez-le à la main.'
            : 'Noté dans votre agenda ? Ouvrez la pièce jointe pour le mettre à jour, ou changez l’heure à la main.'];
        if (array_filter($cancelled, static fn (array $data): bool => isset($data['package'])) !== []) {
            $notes[] = 'Arzu doit encore décider si cette séance est rendue à votre forfait. Vous verrez les séances qui vous restent dans « Mes rendez-vous ».';
        }

        return self::compose(
            $site,
            "{$subject} : " . self::shortMoment($first['startsAt']),
            self::greeting($first),
            $title,
            'gone',
            ['when' => self::moment($first['startsAt']), 'lines' => $lines],
            $notes,
            [['label' => 'Prendre un autre rendez-vous', 'url' => $site . '/reservation']],
            lead: implode("\n\n", [
                ...($message === null ? [] : [self::ownerMessage($message)]),
                ...($kept === [] ? [] : ['Vous gardez : ' . implode(', ', $keptLabels) . '.']),
            ]) ?: null,
        );
    }

    /**
     * Un mot d'Arzu à qui vient ce jour-là ; le rendez-vous, lui, tient.
     *
     * @param VisitMail $visit
     * @return Mail
     */
    public static function dayMessage(array $visit, string $message, string $site): array
    {
        $first = $visit['services'][0];

        return self::compose(
            $site,
            'Votre rendez-vous ' . self::shortMoment($first['startsAt']) . ' : un message d’Arzu',
            self::greeting($first),
            'Arzu vous écrit',
            'taken',
            ['when' => self::moment($first['startsAt']), 'lines' => self::visitLines($visit)],
            [self::CHANGE_RULE],
            [self::manageAction($first['manageUrl']), self::callAction()],
            lead: self::ownerMessage($message),
        );
    }

    /**
     * Le lendemain, à tout le monde et une seule fois. Le même message pour
     * chacun : demander seulement à qui est content est interdit par Google.
     *
     * @return Mail
     */
    public static function reviewRequest(string $greeting, string $site): array
    {
        return self::compose(
            $site,
            'Votre avis sur votre visite chez Arbeauté',
            $greeting,
            'Merci de votre visite',
            'plain',
            ['lines' => []],
            [
                'Votre avis aide d’autres personnes à choisir, et aide Arzu à s’améliorer. Une phrase suffit, et cela prend une minute.',
                'Quelque chose ne vous a pas plu ? Vous pouvez aussi répondre à cet e-mail, Arzu le lira.',
                'Vous ne recevrez ce message qu’une seule fois.',
            ],
            [['label' => 'Donner mon avis sur Google', 'url' => Contact::REVIEW_URL]],
        );
    }

    private static function ownerMessage(string $message): string
    {
        return '« ' . trim($message) . ' »';
    }

    /**
     * Toute la réservation en un message, un prix par date et aucun total. Le
     * bouton d'agenda n'ajoute qu'un événement : il disparaît dès deux dates.
     *
     * @param non-empty-list<VisitMail> $visits par date
     * @return Mail
     */
    public static function booking(array $visits, string $site): array
    {
        $first = $visits[0]['services'][0];
        $count = count($visits);
        if ($count === 1) {
            return self::compose(
                $site,
                'Rendez-vous confirmé : ' . self::shortMoment($first['startsAt']),
                self::greeting($first),
                'Votre rendez-vous est confirmé',
                'taken',
                ['when' => self::moment($first['startsAt']), 'lines' => self::visitLines($visits[0])],
                [...self::consentNotes($visits[0]['services']), self::CHANGE_RULE],
                [self::calendarAction(self::wholeVisit($visits[0])), self::manageAction($first['manageUrl']), ...self::consentActions($visits[0]['services'])],
            );
        }

        $services = array_merge(...array_column($visits, 'services'));

        return self::compose(
            $site,
            "{$count} rendez-vous confirmés, dès le " . self::withoutYear(French::longDate($first['startsAt'])),
            self::greeting($first),
            "Vos {$count} rendez-vous sont confirmés",
            'taken',
            ['visits' => array_map(static fn (array $visit): array => ['date' => self::moment($visit['services'][0]['startsAt']), 'lines' => self::visitLines($visit)], $visits), 'lines' => []],
            [...self::consentNotes($services), self::CHANGE_RULE],
            [self::manageAction($first['manageUrl']), ...self::consentActions($services)],
        );
    }

    /**
     * @param VisitMail $visit
     * @return Mail
     */
    public static function visitRescheduled(array $visit, string $site): array
    {
        $first = $visit['services'][0];

        return self::compose(
            $site,
            'Rendez-vous déplacé : ' . self::shortMoment($first['startsAt']),
            self::greeting($first),
            'Votre rendez-vous est déplacé',
            'taken',
            [
                'when' => self::moment($first['startsAt']),
                'before' => isset($first['previousStartsAt']) ? self::moment($first['previousStartsAt']) : null,
                'lines' => self::visitLines($visit),
            ],
            [...self::consentNotes($visit['services']), self::CHANGE_RULE],
            [self::calendarAction(self::wholeVisit($visit)), self::manageAction($first['manageUrl']), ...self::consentActions($visit['services'])],
        );
    }

    /**
     * Le rappel, deux jours ouvrables avant. « Demain » est absent : un rattrapage
     * peut partir le jour même sans annoncer une fausse date. Il est réservé au
     * second, `$eve`, que la file écarte s'il ne part pas la veille.
     *
     * @param AppointmentMail $data
     * @return Mail
     */
    public static function reminder(array $data, ?DateTimeImmutable $changeDeadline, string $site, bool $eve = false): array
    {
        return self::composeReminder([$data], self::serviceLines($data), $changeDeadline, $site, $eve);
    }

    /**
     * @param VisitMail $visit
     * @return Mail
     */
    public static function visitReminder(array $visit, ?DateTimeImmutable $changeDeadline, string $site, bool $eve = false): array
    {
        return self::composeReminder($visit['services'], self::visitLines($visit), $changeDeadline, $site, $eve);
    }

    /**
     * @param non-empty-list<AppointmentMail> $services
     * @param list<string> $lines
     * @return Mail
     */
    private static function composeReminder(array $services, array $lines, ?DateTimeImmutable $changeDeadline, string $site, bool $eve): array
    {
        $data = $services[0];

        return self::compose(
            $site,
            $eve ? 'À demain, ' . LocalTime::formatSlotTime($data['startsAt']) : 'Rappel : rendez-vous ' . self::shortMoment($data['startsAt']),
            self::greeting($data),
            $eve ? 'À demain' : 'Votre rendez-vous approche',
            'taken',
            ['when' => self::moment($data['startsAt']), 'lines' => $lines],
            [...self::consentNotes($services), $changeDeadline !== null
                ? 'Un empêchement ? Vous pouvez déplacer ou annuler jusqu’au ' . self::moment($changeDeadline) . '. Après, la séance est due à 100 %.'
                : 'Un empêchement ? Appelez Arzu dès que possible. En cas d’absence, la séance est due à 100 %.'],
            [$changeDeadline !== null ? self::manageAction($data['manageUrl']) : self::callAction(), ...self::consentActions($services)],
        );
    }

    /**
     * Une série en un seul message : douze e-mails à la même personne seraient
     * pénibles à recevoir et entameraient le quota d'envoi.
     *
     * @param AppointmentMail $data
     * @param list<DateTimeImmutable> $occurrences
     * @return Mail
     */
    public static function series(array $data, array $occurrences, string $site): array
    {
        $count = count($occurrences);

        return self::compose(
            $site,
            "{$count} rendez-vous confirmés, dès le " . self::withoutYear(French::longDate($occurrences[0] ?? $data['startsAt'])),
            self::greeting($data),
            "Vos {$count} rendez-vous sont confirmés",
            'taken',
            ['dates' => array_map(self::moment(...), $occurrences), 'lines' => self::serviceLines($data, perSession: true)],
            [...self::consentNotes([$data]), self::CHANGE_RULE],
            [self::manageAction($data['manageUrl']), ...self::consentActions([$data])],
        );
    }

    /**
     * Le bilan du dimanche soir, le seul message régulier d'Arzu. Les absences
     * ne s'affichent que s'il y en a.
     *
     * @param WeeklyDigest $data
     * @return Mail
     */
    public static function weeklyDigest(array $data, string $site): array
    {
        $visits = $data['visitCount'];
        $upcoming = $data['upcomingCount'] === 0 ? 'Aucun rendez-vous' : "{$data['upcomingCount']} rendez-vous";

        return self::compose(
            $site,
            'Votre semaine : ' . match (true) {
                $visits === 0 => 'aucune personne reçue',
                $visits === 1 => '1 personne reçue',
                default => "{$visits} personnes reçues",
            },
            'Arzu',
            'Votre semaine ' . self::withoutYear($data['periodLabel']),
            'plain',
            ['lines' => [], 'rows' => [
                ['Personnes reçues', (string) $visits],
                ...($visits === 0 ? [] : [['Temps de soin', $data['workedLabel']], ['Montant réalisé', French::price($data['revenueCents'])]]),
                ...($visits === 0 || $data['topServiceLabel'] === null ? [] : [['Soin le plus donné', $data['topServiceLabel']]]),
                ...($data['noShowCount'] > 0 ? [['Absences notées', (string) $data['noShowCount']]] : []),
                ['Semaine qui commence', $upcoming],
            ]],
            [],
            [['label' => 'Ouvrir mon agenda', 'url' => $site . '/admin']],
            forOwner: true,
        );
    }

    /**
     * À Arzu : le numéro en toutes lettres, la réponse la plus rapide étant
     * souvent un appel. Le nom reste hors de l'objet, conservé dans le journal
     * des envois même après l'effacement des coordonnées.
     *
     * @param LateRequestMail $data
     * @return Mail
     */
    public static function lateRequestSubmitted(array $data, string $site): array
    {
        $name = trim(implode(' ', array_filter([trim((string) $data['customerFirstName']), trim($data['customerLastName'])])));
        $comment = trim((string) ($data['comment'] ?? ''));

        return self::compose(
            $site,
            'Nouvelle demande : ' . self::shortMoment($data['requestedStartsAt']),
            'Arzu',
            "{$name} aimerait venir",
            'waiting',
            ['when' => self::moment($data['requestedStartsAt']), 'lines' => [...self::requestLines($data), $data['customerPhone']]],
            [...($comment === '' ? [] : ["« {$comment} »"]), 'Rien n’est réservé tant que vous n’avez pas répondu.', 'Sans réponse à ' . LocalTime::formatSlotTime($data['answerBy']) . ', la demande sera close et la personne en sera prévenue.'],
            [
                ['label' => 'Répondre à la demande', 'url' => $site . '/admin/demandes'],
                ['label' => 'Appeler', 'url' => 'tel:' . (string) preg_replace('/[^+\d]/', '', $data['customerPhone'])],
            ],
            forOwner: true,
        );
    }

    /**
     * L'accusé : il dit clairement que ce n'est pas encore un rendez-vous.
     *
     * @param LateRequestMail $data
     * @return Mail
     */
    public static function lateRequestReceived(array $data, string $site): array
    {
        return self::compose(
            $site,
            'Demande reçue : ' . self::shortMoment($data['requestedStartsAt']),
            self::greeting($data),
            'Votre demande est bien arrivée',
            'waiting',
            ['when' => self::moment($data['requestedStartsAt']), 'lines' => self::requestLines($data)],
            [
                'Ce n’est pas encore un rendez-vous. Arzu vous répond par e-mail dès que possible : attendez sa réponse avant de venir.',
                'Si elle n’a pas pu répondre à ' . LocalTime::formatSlotTime($data['answerBy']) . ', votre demande sera close et vous recevrez un e-mail.',
            ],
            [['label' => 'Voir ma demande', 'url' => $data['manageUrl']], self::callAction()],
        );
    }

    /**
     * Le refus : court, et il rouvre le calendrier et le téléphone.
     *
     * @param LateRequestMail $data
     * @return Mail
     */
    public static function lateRequestDeclined(array $data, ?string $declineReason, string $site): array
    {
        $reason = trim((string) $declineReason);

        return self::compose(
            $site,
            'Demande non acceptée : ' . self::shortMoment($data['requestedStartsAt']),
            self::greeting($data),
            'Arzu ne peut pas vous recevoir à cette heure',
            'gone',
            ['when' => self::moment($data['requestedStartsAt']), 'lines' => [$data['serviceLabel']]],
            [...($reason === '' ? [] : ["Son message : « {$reason} »"]), 'D’autres heures sont libres en ligne.'],
            [['label' => 'Choisir une autre heure', 'url' => $site . '/reservation'], self::callAction()],
        );
    }

    /**
     * Personne n'a répondu à temps : dire avant tout de ne pas se déplacer.
     *
     * @param LateRequestMail $data
     * @return Mail
     */
    public static function lateRequestExpired(array $data, string $site): array
    {
        return self::compose(
            $site,
            'Demande sans réponse : ' . self::shortMoment($data['requestedStartsAt']),
            self::greeting($data),
            'Arzu n’a pas pu vous répondre à temps',
            'gone',
            ['when' => self::moment($data['requestedStartsAt']), 'lines' => [$data['serviceLabel']]],
            ['Votre demande est close et vous n’avez pas de rendez-vous : merci de ne pas vous déplacer.', 'D’autres heures sont libres en ligne.'],
            [['label' => 'Choisir une autre heure', 'url' => $site . '/reservation'], self::callAction()],
        );
    }

    /**
     * Le code de connexion. L'objet reste dans le journal des envois : le code
     * n'y figure pas.
     *
     * @return Mail
     */
    public static function loginCode(string $greeting, string $code, int $validMinutes, string $site): array
    {
        return self::compose(
            $site,
            'Votre code pour « Mes rendez-vous »',
            $greeting,
            'Votre code de connexion',
            'waiting',
            ['when' => $code, 'lines' => ["Valable {$validMinutes} minutes"]],
            ['Recopiez-le sur le site. Ne le donnez à personne : ni Arzu ni le site ne vous le demanderont par téléphone ou par message.', 'Vous n’avez rien demandé ? Ignorez cet e-mail, votre espace reste fermé.'],
            [],
        );
    }

    /**
     * Le code qui confirme une nouvelle adresse.
     *
     * @return Mail
     */
    public static function newEmailCode(string $greeting, string $code, int $validMinutes, string $site): array
    {
        return self::compose(
            $site,
            'Votre code pour changer d’adresse',
            $greeting,
            'Confirmez votre nouvelle adresse',
            'waiting',
            ['when' => $code, 'lines' => ["Valable {$validMinutes} minutes"]],
            ['Recopiez-le dans « Mes rendez-vous ». Vos prochains messages arriveront alors ici.', 'Vous n’avez rien demandé ? Ignorez cet e-mail, rien ne changera.'],
            [],
        );
    }

    /**
     * À l'ancienne adresse. Il ne cite pas la nouvelle : cette boîte n'est
     * peut-être plus lue par la même personne.
     *
     * @return Mail
     */
    public static function emailChanged(string $greeting, string $site): array
    {
        return self::compose(
            $site,
            'Votre adresse e-mail a changé',
            $greeting,
            'Votre adresse e-mail a changé',
            'plain',
            ['lines' => []],
            ['Vos confirmations et vos rappels arriveront à votre nouvelle adresse, plus ici.', 'Ce n’est pas vous ? Appelez Arzu dès que possible.'],
            [self::callAction()],
        );
    }

    /** « lundi 17 août 2026 à 14:00 ». */
    private static function moment(DateTimeImmutable $instant): string
    {
        return French::longDate($instant) . ' à ' . LocalTime::formatSlotTime($instant);
    }

    /** Pour l'objet, que les téléphones coupent vers quarante signes. */
    private static function shortMoment(DateTimeImmutable $instant): string
    {
        return self::withoutYear(French::longDate($instant)) . ' à ' . LocalTime::formatSlotTime($instant);
    }

    private static function withoutYear(string $date): string
    {
        return (string) preg_replace('/ \d{4}\b/', '', $date);
    }

    /** @param array{customerFirstName: ?string, customerLastName: string} $data */
    private static function greeting(array $data): string
    {
        $first = trim((string) $data['customerFirstName']);

        return $first !== '' ? $first : trim($data['customerLastName']);
    }

    private static function installments(int $count): string
    {
        return $count === 1 ? 'en une fois' : "en {$count} fois";
    }

    /**
     * Le soin et ce qu'il coûte, sur deux ou trois lignes.
     *
     * @param AppointmentMail $data
     * @return list<string>
     */
    private static function serviceLines(array $data, bool $perSession = false): array
    {
        $package = $data['package'] ?? null;

        return match (true) {
            $package !== null && $package['isInitialAppointment'] => [
                $data['serviceLabel'],
                "{$package['name']}, {$package['sessionCount']} séances",
                French::price($package['priceCents']) . ', à payer sur place ' . self::installments($package['installmentCount']),
            ],
            $package !== null => [$data['serviceLabel'], 'Inclus dans : ' . $package['name']],
            $data['hasRealdeals'] => [$data['serviceLabel'], self::REALDEALS_INSTRUCTION],
            $data['priceCents'] === 0 => [$data['serviceLabel'], 'Offert'],
            default => [$data['serviceLabel'], French::price($data['priceCents']) . ($perSession ? ' par séance' : '') . ', à payer sur place'],
        };
    }

    /** @param AppointmentMail $data */
    private static function timedLabel(array $data): string
    {
        return LocalTime::formatSlotTime($data['startsAt']) . ' ' . $data['serviceLabel'];
    }

    /**
     * Les soins à leur heure, ce que les forfaits couvrent, puis le prix du reste.
     *
     * @param VisitMail $visit
     * @return list<string>
     */
    private static function visitLines(array $visit): array
    {
        $lines = array_map(self::timedLabel(...), $visit['services']);
        foreach ($visit['services'] as $data) {
            if (isset($data['package'])) {
                $lines = [...$lines, ...array_slice(self::serviceLines($data), 1)];
            }
        }

        return $visit['price'] === null ? $lines : [...$lines, $visit['price']];
    }

    /**
     * La visite comme un seul événement d'agenda.
     *
     * @param VisitMail $visit
     * @return AppointmentMail
     */
    private static function wholeVisit(array $visit): array
    {
        $services = $visit['services'];

        return [
            'serviceLabel' => implode(' + ', array_column($services, 'serviceLabel')),
            'endsAt' => $services[count($services) - 1]['endsAt'],
            'package' => null,
        ] + $services[0];
    }

    /**
     * @param LateRequestMail $data
     * @return list<string>
     */
    private static function requestLines(array $data): array
    {
        return [$data['serviceLabel'], $data['hasRealdeals'] ? self::REALDEALS_INSTRUCTION : French::price($data['priceCents'])];
    }

    /**
     * @param AppointmentMail $data
     * @return array{label: string, url: string}
     */
    private static function calendarAction(array $data): array
    {
        $label = isset($data['package']) ? $data['package']['name'] . ' — ' . $data['serviceLabel'] : $data['serviceLabel'];
        $format = static fn (DateTimeImmutable $instant): string => $instant->setTimezone(LocalTime::utc())->format('Ymd\THis\Z');

        return ['label' => 'Ajouter à mon agenda', 'url' => 'https://calendar.google.com/calendar/render?' . http_build_query([
            'action' => 'TEMPLATE',
            'text' => $label . ' — ' . Contact::NAME,
            'dates' => $format($data['startsAt']) . '/' . $format($data['endsAt']),
            'details' => 'Rendez-vous chez ' . Contact::NAME . ".\nTéléphone : " . Contact::PHONE . "\nMes rendez-vous : " . Contact::WEBSITE . "/mes-rendez-vous\nPlan : " . Contact::MAPS_URL,
            'location' => Contact::ADDRESS,
        ])];
    }

    /** @return array{label: string, url: string} */
    private static function manageAction(string $url): array
    {
        return ['label' => 'Déplacer ou annuler', 'url' => $url];
    }

    /**
     * Les formulaires à apporter, chacun une fois.
     *
     * @param list<AppointmentMail> $services
     * @return array<string, string> le soin, par adresse du formulaire
     */
    private static function consentForms(array $services): array
    {
        $forms = [];
        foreach ($services as $data) {
            if (isset($data['consentFormUrl'])) {
                $forms[$data['consentFormUrl']] ??= $data['serviceLabel'];
            }
        }

        return $forms;
    }

    /**
     * @param list<AppointmentMail> $services
     * @return list<string>
     */
    private static function consentNotes(array $services): array
    {
        return match (count(self::consentForms($services))) {
            0 => [],
            1 => ['Un formulaire est à apporter : imprimez-le, remplissez-le et prenez-le avec vous. Sans lui, le soin ne peut pas commencer.'],
            default => ['Des formulaires sont à apporter : imprimez-les, remplissez-les et prenez-les avec vous. Sans eux, les soins ne peuvent pas commencer.'],
        };
    }

    /**
     * @param list<AppointmentMail> $services
     * @return list<Action>
     */
    private static function consentActions(array $services): array
    {
        $forms = self::consentForms($services);
        $actions = [];
        foreach ($forms as $url => $service) {
            $actions[] = ['label' => count($forms) === 1 ? 'Ouvrir le formulaire' : "Formulaire : {$service}", 'url' => $url];
        }

        return $actions;
    }

    /** @return Action */
    private static function callAction(): array
    {
        return ['label' => 'Appeler Arzu', 'url' => Contact::PHONE_LINK];
    }

    /**
     * Le texte et le HTML sortent des mêmes données : ils ne peuvent pas se
     * contredire. `$lead` se lit entre le titre et le bloc.
     *
     * @param 'taken'|'waiting'|'gone'|'plain' $kind
     * @param Card $card
     * @param list<string> $notes
     * @param list<Action> $actions
     * @return Mail
     */
    private static function compose(string $site, string $subject, string $greeting, string $title, string $kind, array $card, array $notes, array $actions, bool $forOwner = false, ?string $lead = null): array
    {
        return [
            'subject' => $subject,
            'text' => self::text($greeting, $title, $lead, $kind, $card, $notes, $actions, $forOwner),
            'html' => self::html($site, $greeting, $title, $lead, $kind, $card, $notes, $actions, $forOwner),
        ];
    }

    /**
     * @param Card $card
     * @param list<string> $notes
     * @param list<Action> $actions
     */
    private static function text(string $greeting, string $title, ?string $lead, string $kind, array $card, array $notes, array $actions, bool $forOwner): string
    {
        $block = [
            ...(isset($card['when']) ? [mb_ucfirst($card['when'])] : []),
            ...(isset($card['before']) ? ['Avant : ' . $card['before']] : []),
            ...array_map(mb_ucfirst(...), $card['dates'] ?? []),
            ...array_map(static fn (array $visit): string => implode("\n", [mb_ucfirst($visit['date']), ...$visit['lines']]) . "\n", $card['visits'] ?? []),
            ...$card['lines'],
            ...array_map(static fn (array $row): string => "{$row[0]} : {$row[1]}", $card['rows'] ?? []),
            ...($kind === 'taken' ? [Contact::ADDRESS] : []),
        ];
        $links = array_map(static fn (array $action): string => $action['label'] . ' : ' . (string) preg_replace('/^tel:/', '', $action['url']), $actions);
        $footer = $forOwner ? Contact::NAME : Contact::NAME . "\n" . Contact::ADDRESS . "\n" . Contact::PHONE . "\nUne question ? Répondez à cet e-mail.";
        $parts = ["Bonjour {$greeting},", $title . '.', ...($lead === null ? [] : [$lead]), implode("\n", $block), ...$notes, ...($links === [] ? [] : [implode("\n", $links)]), $footer];

        return implode("\n\n", $parts);
    }

    /**
     * Mise en page en tableaux et styles en ligne : Outlook et Gmail ignorent
     * le reste. Le nœud du fil n'apparaît que si une heure est vraiment prise.
     *
     * @param Card $card
     * @param list<string> $notes
     * @param list<Action> $actions
     */
    private static function html(string $site, string $greeting, string $title, ?string $lead, string $kind, array $card, array $notes, array $actions, bool $forOwner): string
    {
        $p = static fn (string $html, string $style = ''): string => "<p style=\"margin:0;{$style}\">{$html}</p>";
        $struck = $kind === 'gone' ? 'text-decoration:line-through;color:' . self::MUTED . ';' : '';
        // Un code se recopie : en Georgia, ses zéros se lisent « o ».
        $date = ctype_digit($card['when'] ?? '')
            ? 'font-family:' . self::SANS . ';font-size:30px;line-height:1.3;font-weight:600;letter-spacing:4px'
            : 'font-family:' . self::SERIF . ';font-size:24px;line-height:1.3;' . $struck;
        $block = '';
        if (isset($card['when'])) {
            $block .= $p(self::e(str_replace(' à ', ' à ', mb_ucfirst($card['when']))), $date);
        }
        if (isset($card['before'])) {
            $block .= $p('Avant : <span style="text-decoration:line-through">' . self::e($card['before']) . '</span>', 'padding-top:4px;color:' . self::MUTED);
        }
        foreach ($card['dates'] ?? [] as $line) {
            $block .= $p(self::e(mb_ucfirst($line)), 'padding:0 0 6px;font-family:' . self::SERIF . ';font-size:18px;line-height:1.3');
        }
        foreach ($card['visits'] ?? [] as $visit) {
            $block .= $p(self::e(mb_ucfirst($visit['date'])), 'padding:12px 0 4px;font-family:' . self::SERIF . ';font-size:18px;line-height:1.3');
            foreach ($visit['lines'] as $line) {
                $block .= $p(self::e($line));
            }
        }
        foreach ($card['lines'] as $index => $line) {
            $block .= $p(self::e($line), $index === 0 ? 'padding-top:12px;font-weight:600' : '');
        }
        if ($kind === 'taken') {
            $block .= $p('<a href="' . self::e(Contact::MAPS_URL) . '" style="color:' . self::INK . '">' . self::e(Contact::ADDRESS) . '</a>', 'padding-top:12px');
        }
        foreach ($card['rows'] ?? [] as [$label, $value]) {
            $block .= '<tr><td style="padding:12px 16px 12px 0;border-top:1px solid ' . self::LINE . ';color:' . self::MUTED . '">' . self::e($label) . '</td>'
                . '<td align="right" style="padding:12px 0;border-top:1px solid ' . self::LINE . ';font-weight:600">' . self::e($value) . '</td></tr>';
        }
        $table = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"';
        $block = $kind === 'plain'
            ? "{$table}>{$block}</table>"
            : "{$table} style=\"border-collapse:separate\"><tr><td style=\"padding:22px 24px;border-radius:12px;" . match ($kind) {
                'taken' => 'background:' . self::POWDER . ';border:2px solid ' . self::POWDER,
                'waiting' => 'border:2px dashed ' . self::LINE,
                default => 'border:2px solid ' . self::LINE,
            } . "\">{$block}</td></tr></table>";

        $buttons = '';
        foreach ($actions as $index => $action) {
            $style = $index === 0 ? 'background:' . self::PLUM . ';color:#ffffff' : 'background:' . self::PAPER . ';color:' . self::PLUM;
            $buttons .= '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="border-collapse:separate;margin:0 0 10px"><tr><td style="border-radius:10px;border:1px solid ' . self::PLUM . ';' . $style . '">'
                . '<a href="' . self::e($action['url']) . '" style="display:inline-block;padding:13px 22px;border-radius:10px;font-weight:600;text-decoration:none;' . $style . '">' . self::e($action['label']) . '</a></td></tr></table>';
        }
        $body = implode('', array_map(static fn (string $note): string => $p(nl2br(self::e($note)), 'padding-top:20px'), $notes));
        $knot = $kind === 'taken' ? '<img src="' . self::e($site) . '/images/fil-email.png" alt="" width="180" height="42" style="display:block;border:0;margin:0 0 14px" />' : '';
        $footer = $forOwner ? self::e(Contact::NAME) : self::e(Contact::NAME) . ', <a href="' . self::e(Contact::MAPS_URL) . '" style="color:' . self::MUTED . '">' . self::e(Contact::ADDRESS) . '</a><br />'
            . '<a href="' . Contact::PHONE_LINK . '" style="color:' . self::MUTED . '">' . Contact::PHONE . '</a><br />Une question ? Répondez à cet e-mail.';
        // L'aperçu de la boîte de réception : le soin, que l'objet ne dit pas.
        $preview = self::e(implode(', ', array_merge($card['lines'], ...array_column($card['visits'] ?? [], 'lines'))));

        return '<!doctype html>
<html lang="fr">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="color-scheme" content="light" />
    <title>' . self::e($title) . '</title>
  </head>
  <body style="margin:0;padding:0;background:' . self::PAPER . '">
    <div style="display:none;max-height:0;overflow:hidden">' . $preview . '</div>
    ' . $table . ' style="background:' . self::PAPER . '"><tr><td align="center" style="padding:32px 20px">
      ' . $table . ' style="max-width:520px"><tr><td align="left" style="font-family:' . self::SANS . ';font-size:16px;line-height:1.55;color:' . self::INK . '">
        ' . $p(self::e(Contact::NAME), 'padding-bottom:28px;font-family:' . self::SERIF . ';font-size:22px') . '
        ' . $knot . $p('Bonjour ' . self::e($greeting) . ',') . '
        <h1 style="margin:4px 0 20px;font-family:' . self::SERIF . ';font-size:28px;font-weight:400;line-height:1.2">' . self::e($title) . '</h1>
        ' . ($lead === null ? '' : $p(nl2br(self::e($lead)), 'padding-bottom:20px;font-weight:600')) . $block . $body . '
        <div style="padding-top:24px">' . $buttons . '</div>
        ' . $p($footer, 'margin-top:26px;padding-top:18px;border-top:1px solid ' . self::LINE . ';font-size:14px;color:' . self::MUTED) . '
      </td></tr></table>
    </td></tr></table>
  </body>
</html>';
    }

    /** Le texte inséré dans le HTML vient souvent d'un formulaire. */
    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_COMPAT | ENT_HTML5, 'UTF-8');
    }
}
