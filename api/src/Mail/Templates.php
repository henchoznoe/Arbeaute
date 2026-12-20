<?php

declare(strict_types=1);

namespace Arbeaute\Mail;

use Arbeaute\Reservation\LocalTime;
use Arbeaute\Support\Contact;
use Arbeaute\Support\French;
use DateTimeImmutable;

/**
 * Port de `lib/email/templates.ts` : les neuf e-mails, en texte et en HTML.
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
 *   previousStartsAt?: ?DateTimeImmutable, customerEmail: ?string, package?: ?PackageContext
 * }
 * @phpstan-type LateRequestMail array{
 *   customerFirstName: ?string, customerLastName: string, customerPhone: string, serviceLabel: string,
 *   requestedStartsAt: DateTimeImmutable, priceCents: int, hasRealdeals: bool, comment?: ?string, customerEmail: ?string
 * }
 * @phpstan-type WeeklyDigest array{
 *   periodLabel: string, visitCount: int, workedLabel: string, revenueCents: int,
 *   noShowCount: int, topServiceLabel: ?string, upcomingCount: int
 * }
 */
final class Templates
{
    public const string OWNER = 'Arzu Yurdakul';
    public const string REALDEALS_INSTRUCTION = 'Bon Realdeals à présenter sur place';

    /**
     * Couleurs écrites en dur : les variables CSS ne fonctionnent pas dans un
     * client de messagerie. Elles reprennent les jetons `brand`.
     */
    private const string BUTTON_BACKGROUND = '#9c5566';
    private const string BUTTON_TEXT = '#ffffff';

    /**
     * @param AppointmentMail $data
     * @return Mail
     */
    public static function confirmation(array $data, string $site): array
    {
        $opensPackage = ($data['package']['isInitialAppointment'] ?? false) === true;
        $title = $opensPackage ? 'Votre forfait est confirmé' : 'Votre rendez-vous est confirmé';
        $intro = $opensPackage
            ? 'Bonjour ' . self::greeting($data) . ', votre forfait et votre premier rendez-vous sont bien enregistrés.'
            : 'Bonjour ' . self::greeting($data) . ', votre rendez-vous est bien enregistré.';
        $closing = 'Pour le déplacer ou l’annuler, votre adresse e-mail suffit.';
        $actions = [self::calendarAction($data), self::manageAction($site, $data['customerEmail'])];

        return [
            'subject' => ($opensPackage ? 'Forfait confirmé' : 'Rendez-vous confirmé') . ' — ' . self::moment($data['startsAt']),
            'text' => self::lines([$intro, '', ...self::summaryText($data), '', $closing, ...self::actionsText($actions), '', ...self::textFooter()]),
            'html' => self::wrap($title, [self::e($intro), ...self::summaryHtml($data), self::e($closing)], $actions),
        ];
    }

    /**
     * @param AppointmentMail $data
     * @return Mail
     */
    public static function rescheduled(array $data, string $site): array
    {
        $previous = isset($data['previousStartsAt']) ? 'Ancien horaire : ' . self::moment($data['previousStartsAt']) . '.' : null;
        $intro = 'Bonjour ' . self::greeting($data) . ', votre rendez-vous a bien été déplacé.';
        $actions = [self::calendarAction($data), self::manageAction($site, $data['customerEmail'])];

        return [
            'subject' => 'Rendez-vous déplacé — ' . self::moment($data['startsAt']),
            'text' => self::lines([$intro, ...($previous === null ? [] : ['', $previous]), '', ...self::summaryText($data), '', ...self::actionsText($actions), '', ...self::textFooter()]),
            'html' => self::wrap('Votre rendez-vous a été déplacé', [self::e($intro), ...($previous === null ? [] : [self::e($previous)]), ...self::summaryHtml($data)], $actions),
        ];
    }

    /**
     * @param AppointmentMail $data
     * @return Mail
     */
    public static function cancelled(array $data, string $site): array
    {
        $package = $data['package'] ?? null;
        $intro = 'Bonjour ' . self::greeting($data) . ', votre rendez-vous a bien été annulé.';
        $closing = $package !== null
            ? 'L’institut décidera si cette séance est comptée ou rendue à votre forfait. Le solde sera visible dans « Mes rendez-vous ».'
            : 'Vous pouvez en reprendre un quand vous le souhaitez.';
        $actions = [['label' => 'Prendre un rendez-vous', 'url' => $site . '/reservation']];
        $when = self::moment($data['startsAt']);

        return [
            'subject' => "Rendez-vous annulé — {$when}",
            'text' => self::lines([
                $intro, '',
                ...($package === null ? [] : ['Forfait : ' . $package['name']]),
                'Soin : ' . $data['serviceLabel'],
                "Était prévu le : {$when}",
                '', $closing, ...self::actionsText($actions), '', ...self::textFooter(),
            ]),
            'html' => self::wrap('Votre rendez-vous a été annulé', [
                self::e($intro),
                ...($package === null ? [] : ['<strong>Forfait :</strong> ' . self::e($package['name'])]),
                '<strong>Soin :</strong> ' . self::e($data['serviceLabel']),
                '<strong>Était prévu le :</strong> ' . self::e($when),
                self::e($closing),
            ], $actions),
        ];
    }

    /**
     * Le rappel du matin de la veille. « Demain » est absent : un rattrapage
     * peut partir le jour même sans annoncer une fausse date.
     *
     * @param AppointmentMail $data
     * @return Mail
     */
    public static function reminder(array $data, ?DateTimeImmutable $changeDeadline, string $site): array
    {
        $intro = 'Bonjour ' . self::greeting($data) . ', un petit rappel pour votre rendez-vous chez ' . Contact::NAME . '.';
        $closing = $changeDeadline !== null
            ? 'Vous pouvez le déplacer ou l’annuler en ligne jusqu’au ' . self::moment($changeDeadline) . '.'
            : 'Un empêchement ? Répondez à ce message ou appelez-nous dès que possible au ' . Contact::PHONE . '.';
        $actions = $changeDeadline !== null ? [self::manageAction($site, $data['customerEmail'])] : [];

        return [
            'subject' => 'Rappel — votre rendez-vous ' . self::moment($data['startsAt']),
            'text' => self::lines([$intro, '', ...self::summaryText($data), '', $closing, ...self::actionsText($actions), '', ...self::textFooter()]),
            'html' => self::wrap('Votre rendez-vous approche', [self::e($intro), ...self::summaryHtml($data), self::e($closing)], $actions),
        ];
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
        $intro = 'Bonjour ' . self::greeting($data) . ", vos {$count} rendez-vous sont bien enregistrés.";
        $closing = 'Pour en déplacer un ou l’annuler, votre adresse e-mail suffit.';
        $actions = [self::manageAction($site, $data['customerEmail'])];
        $lines = array_map(self::moment(...), $occurrences);
        $package = $data['package'] ?? null;
        $details = $package !== null
            ? ($package['isInitialAppointment']
                ? [['Forfait', $package['name']], ['Soin', $data['serviceLabel']], ['Séances du forfait', (string) $package['sessionCount']], ['Prix total du forfait', French::price($package['priceCents'])], ['Modalité de paiement sur place', self::installments($package['installmentCount'])]]
                : [['Forfait', $package['name']], ['Soin', $data['serviceLabel']], ['Prix', 'inclus dans le forfait'], ['Modalité de paiement du forfait', self::installments($package['installmentCount']) . ' sur place']])
            : [['Soin', $data['serviceLabel']], $data['hasRealdeals'] ? [null, self::REALDEALS_INSTRUCTION] : ['Prix par séance', French::price($data['priceCents'])]];

        return [
            'subject' => "{$count} rendez-vous confirmés — à partir du " . French::longDate($occurrences[0] ?? $data['startsAt']),
            'text' => self::lines([$intro, '', ...self::pairsText($details), 'Adresse : ' . Contact::ADDRESS, '', ...$lines, '', $closing, ...self::actionsText($actions), '', ...self::textFooter()]),
            'html' => self::wrap("Vos {$count} rendez-vous sont confirmés", [
                self::e($intro),
                ...self::pairsHtml($details),
                '<strong>Adresse :</strong> ' . self::e(Contact::ADDRESS),
                '<ul style="margin:0 0 12px;padding-left:20px">' . implode('', array_map(static fn (string $line): string => '<li>' . self::e($line) . '</li>', $lines)) . '</ul>',
                self::e($closing),
            ], $actions),
        ];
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
        $title = 'Votre semaine ' . $data['periodLabel'];
        if ($data['visitCount'] === 0) {
            $upcoming = $data['upcomingCount'] > 0
                ? "La semaine qui commence en compte {$data['upcomingCount']}."
                : 'Aucun rendez-vous n’est encore pris pour la semaine qui commence.';

            return [
                'subject' => 'Semaine calme ' . $data['periodLabel'],
                'text' => self::lines(['Bonjour Arzu,', '', 'Aucun rendez-vous honoré ' . $data['periodLabel'] . '.', $upcoming, '', Contact::NAME]),
                'html' => self::wrap($title, ['Aucun rendez-vous honoré ' . self::e($data['periodLabel']) . '.', self::e($upcoming)]),
            ];
        }
        $pairs = [
            ['Personnes reçues', (string) $data['visitCount']],
            ['Temps de soin', $data['workedLabel']],
            ['Montant réalisé', French::price($data['revenueCents'])],
            ...($data['topServiceLabel'] === null ? [] : [['Soin le plus donné', $data['topServiceLabel']]]),
            ...($data['noShowCount'] > 0 ? [['Absences notées', (string) $data['noShowCount']]] : []),
            ['Semaine qui commence', "{$data['upcomingCount']} rendez-vous"],
        ];
        $actions = [['label' => 'Ouvrir mon agenda', 'url' => $site . '/admin']];

        return [
            'subject' => "{$data['visitCount']} personnes reçues " . $data['periodLabel'],
            'text' => self::lines(['Bonjour Arzu,', '', 'Voici votre semaine ' . $data['periodLabel'] . '.', '', ...self::pairsText($pairs), '', ...self::actionsText($actions), '', Contact::NAME]),
            'html' => self::wrap($title, ['Voici votre semaine ' . self::e($data['periodLabel']) . '.', ...self::pairsHtml($pairs)], $actions),
        ];
    }

    /**
     * À Arzu : le numéro en toutes lettres, la réponse la plus rapide étant
     * souvent un appel.
     *
     * @param LateRequestMail $data
     * @return Mail
     */
    public static function lateRequestSubmitted(array $data, string $site): array
    {
        $name = trim(implode(' ', array_filter([trim((string) $data['customerFirstName']), trim($data['customerLastName'])])));
        $intro = "{$name} aimerait venir " . self::moment($data['requestedStartsAt']) . '.';
        $closing = 'Rien n’est réservé tant que vous n’avez pas répondu. Le créneau reste libre pour quelqu’un d’autre entre-temps.';
        $actions = [['label' => 'Répondre à la demande', 'url' => $site . '/admin/demandes']];
        $comment = trim((string) ($data['comment'] ?? ''));
        $pairs = [...self::requestPairs($data, true), ['Téléphone', $data['customerPhone']], ...($comment === '' ? [] : [['Message', $comment]])];

        return [
            'subject' => 'Demande pour ' . self::moment($data['requestedStartsAt']),
            'text' => self::lines(['Bonjour Arzu,', '', $intro, '', ...self::pairsText($pairs), '', $closing, ...self::actionsText($actions), '', Contact::NAME]),
            'html' => self::wrap('Une demande de dernière minute', [self::e($intro), ...self::pairsHtml($pairs), self::e($closing)], $actions),
        ];
    }

    /**
     * L'accusé : il dit deux fois que ce n'est pas encore un rendez-vous.
     *
     * @param LateRequestMail $data
     * @return Mail
     */
    public static function lateRequestReceived(array $data, string $site): array
    {
        $intro = 'Bonjour ' . self::greeting($data) . ', votre demande a bien été transmise à ' . self::OWNER . '.';
        $warning = 'Ce n’est pas encore un rendez-vous : l’heure demandée est trop proche pour être réservée en ligne. Vous recevrez un message dès qu’elle aura répondu.';
        $closing = 'Si c’est urgent, appelez directement le ' . Contact::PHONE . '.';
        $actions = [['label' => 'Voir ma demande', 'url' => self::manageUrl($site, $data['customerEmail'])]];
        $pairs = self::requestPairs($data, false);

        return [
            'subject' => 'Demande reçue — ' . self::moment($data['requestedStartsAt']),
            'text' => self::lines([$intro, '', $warning, '', ...self::pairsText($pairs), '', $closing, ...self::actionsText($actions), '', ...self::textFooter()]),
            'html' => self::wrap('Votre demande est bien arrivée', [self::e($intro), self::e($warning), ...self::pairsHtml($pairs), self::e($closing)], $actions),
        ];
    }

    /**
     * Le refus : court, et il rouvre le téléphone et le calendrier.
     *
     * @param LateRequestMail $data
     * @return Mail
     */
    public static function lateRequestDeclined(array $data, ?string $declineReason, string $site): array
    {
        $intro = 'Bonjour ' . self::greeting($data) . ', ' . self::OWNER . ' ne peut malheureusement pas vous recevoir ' . self::moment($data['requestedStartsAt']) . '.';
        $requested = 'Votre demande portait sur ' . $data['serviceLabel'] . '.';
        $reason = trim((string) $declineReason);
        $closing = 'Il reste d’autres heures libres, et vous pouvez aussi appeler le ' . Contact::PHONE . '.';
        $actions = [['label' => 'Voir les heures libres', 'url' => $site . '/reservation']];

        return [
            'subject' => 'Demande non retenue — ' . French::longDate($data['requestedStartsAt']),
            'text' => self::lines([$intro, $requested, ...($reason === '' ? [] : ['', $reason]), '', $closing, ...self::actionsText($actions), '', ...self::textFooter()]),
            'html' => self::wrap('Cette heure n’a pas pu être retenue', [self::e($intro), self::e($requested), ...($reason === '' ? [] : [self::e($reason)]), self::e($closing)], $actions),
        ];
    }

    /** Sans adresse, le lien retombe sur l'écran d'identification ordinaire. */
    public static function manageUrl(string $site, ?string $email): string
    {
        $address = trim((string) $email);

        return $address === '' ? $site . '/mes-rendez-vous' : $site . '/mes-rendez-vous/connexion?' . http_build_query(['email' => $address]);
    }

    /** « lundi 17 août 2026 à 14:00 ». */
    private static function moment(DateTimeImmutable $instant): string
    {
        return French::longDate($instant) . ' à ' . LocalTime::formatSlotTime($instant);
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
     * @param AppointmentMail $data
     * @return list<array{0: ?string, 1: string}>
     */
    private static function summaryPairs(array $data): array
    {
        $package = $data['package'] ?? null;
        $head = match (true) {
            $package !== null && $package['isInitialAppointment'] => [
                ['Forfait', $package['name']], ['Premier soin', $data['serviceLabel']], ['Séances', (string) $package['sessionCount']],
                ['Prix total du forfait', French::price($package['priceCents'])], ['Modalité de paiement sur place', self::installments($package['installmentCount'])],
            ],
            $package !== null => [
                ['Forfait', $package['name']], ['Soin', $data['serviceLabel']], ['Prix', 'inclus dans le forfait'],
                ['Modalité de paiement du forfait', self::installments($package['installmentCount']) . ' sur place'],
            ],
            default => [['Soin', $data['serviceLabel']], $data['hasRealdeals'] ? [null, self::REALDEALS_INSTRUCTION] : ['Prix', French::price($data['priceCents'])]],
        };

        return [...$head, ['Date', French::longDate($data['startsAt'])], ['Heure', LocalTime::formatSlotTime($data['startsAt'])], ['Adresse', Contact::ADDRESS]];
    }

    /**
     * @param AppointmentMail $data
     * @return list<string>
     */
    private static function summaryText(array $data): array
    {
        return self::pairsText(self::summaryPairs($data));
    }

    /**
     * @param AppointmentMail $data
     * @return list<string>
     */
    private static function summaryHtml(array $data): array
    {
        return self::pairsHtml(self::summaryPairs($data));
    }

    /**
     * @param LateRequestMail $data
     * @return list<array{0: ?string, 1: string}>
     */
    private static function requestPairs(array $data, bool $forAdmin): array
    {
        return [
            ['Soin', $data['serviceLabel']],
            ['Date', French::longDate($data['requestedStartsAt'])],
            ['Heure', LocalTime::formatSlotTime($data['requestedStartsAt'])],
            ...($data['hasRealdeals'] ? ($forAdmin ? [] : [[null, self::REALDEALS_INSTRUCTION]]) : [['Prix', French::price($data['priceCents'])]]),
        ];
    }

    /**
     * Une paire sans libellé est une phrase seule (la mention Realdeals).
     *
     * @param list<array{0: ?string, 1: string}> $pairs
     * @return list<string>
     */
    private static function pairsText(array $pairs): array
    {
        return array_map(static fn (array $pair): string => $pair[0] === null ? $pair[1] : "{$pair[0]} : {$pair[1]}", $pairs);
    }

    /**
     * @param list<array{0: ?string, 1: string}> $pairs
     * @return list<string>
     */
    private static function pairsHtml(array $pairs): array
    {
        return array_map(static fn (array $pair): string => $pair[0] === null ? self::e($pair[1]) : '<strong>' . self::e($pair[0]) . ' :</strong> ' . self::e($pair[1]), $pairs);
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
            'details' => 'Rendez-vous chez ' . Contact::NAME . ".\nTéléphone : " . Contact::PHONE . "\nMes rendez-vous : " . Contact::WEBSITE . '/mes-rendez-vous',
            'location' => Contact::ADDRESS,
        ])];
    }

    /** @return array{label: string, url: string} */
    private static function manageAction(string $site, ?string $email): array
    {
        return ['label' => 'Déplacer ou annuler', 'url' => self::manageUrl($site, $email)];
    }

    /**
     * @param list<array{label: string, url: string}> $actions
     * @return list<string>
     */
    private static function actionsText(array $actions): array
    {
        return array_map(static fn (array $action): string => "{$action['label']} : {$action['url']}", $actions);
    }

    /** @return list<string> */
    private static function textFooter(): array
    {
        return [self::replyNotice(), '', "À bientôt,\n" . self::OWNER . ' — ' . Contact::NAME];
    }

    private static function replyNotice(): string
    {
        return 'Une question ? Répondez à ce message, il arrive sur ' . Contact::EMAIL . '.';
    }

    /** @param list<string> $lines */
    private static function lines(array $lines): string
    {
        return implode("\n", $lines);
    }

    /** Le texte inséré dans le HTML vient souvent d'un formulaire. */
    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_COMPAT | ENT_HTML5, 'UTF-8');
    }

    /**
     * Boutons en tableau, jamais en `<a>` stylé : Outlook ignore la plupart
     * des styles posés sur un lien.
     *
     * @param list<string> $body
     * @param list<array{label: string, url: string}> $actions
     */
    private static function wrap(string $title, array $body, array $actions = []): string
    {
        $paragraphs = implode("\n", array_map(static fn (string $line): string => "      <p style=\"margin:0 0 12px\">{$line}</p>", $body));
        $buttons = $actions === [] ? '' : "\n      <div style=\"margin:20px 0 0\">\n" . implode("\n", array_map(static fn (array $action): string => '      <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 10px">
        <tr>
          <td style="border-radius:10px;background:' . self::BUTTON_BACKGROUND . '">
            <a href="' . self::e($action['url']) . '" style="display:inline-block;padding:12px 22px;font-size:15px;font-weight:600;color:' . self::BUTTON_TEXT . ';text-decoration:none">' . self::e($action['label']) . '</a>
          </td>
        </tr>
      </table>', $actions)) . "\n      </div>";

        return '<!doctype html>
<html lang="fr">
  <body style="margin:0;padding:24px;background:#faf7f5;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,sans-serif;color:#241c19;line-height:1.6">
    <div style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:16px;padding:28px">
      <p style="margin:0 0 4px;font-size:12px;letter-spacing:.12em;text-transform:uppercase;color:#9c5566">' . self::e(Contact::NAME) . '</p>
      <h1 style="margin:0 0 20px;font-size:22px;line-height:1.25">' . self::e($title) . '</h1>
' . $paragraphs . $buttons . '
      <hr style="margin:24px 0;border:none;border-top:1px solid #ece5e1" />
      <p style="margin:0;font-size:13px;color:#6d605b">
        ' . self::e(Contact::NAME) . ' · ' . self::e(Contact::ADDRESS) . '<br />
        ' . self::e(Contact::PHONE) . '<br />
        ' . self::e(self::replyNotice()) . '
      </p>
    </div>
  </body>
</html>';
    }
}
