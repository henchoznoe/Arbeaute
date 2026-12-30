<?php

declare(strict_types=1);

namespace Arbeaute\Http;

/**
 * Port de `lib/actions/messages.ts` et des messages des actions publiques. Ils
 * suivent `docs/vocabulaire.md` : dire ce qui s'est passé, puis nommer le geste.
 */
final class Messages
{
    public const string CUSTOMER_SESSION_EXPIRED = 'Votre session a expiré. Indiquez à nouveau votre adresse e-mail, puis recommencez.';
    public const string CUSTOMER_WRONG_ORIGIN = 'Cette action n’est pas partie de l’écran attendu. Rechargez « Mes rendez-vous », puis recommencez.';
    public const string ADMIN_SESSION_EXPIRED = 'Votre session a expiré. Reconnectez-vous, puis recommencez.';
    public const string BOOKING_FAILED = 'La réservation n’a pas pu être confirmée. Vérifiez vos informations et le créneau choisi.';
    public const string INVALID_CUSTOMER = 'Certaines coordonnées ne sont pas valides. Vérifiez votre adresse e-mail et votre numéro de téléphone.';
    public const string SLOT_TAKEN = 'Ce créneau vient d’être réservé. Choisissez-en un autre, s’il vous plaît.';
    public const string PACKAGE_AVAILABLE = 'Ce soin est compris dans un forfait encore actif. Nous vous redirigeons pour utiliser une séance, sans compter le prix normal.';
    /** `%s` : « Mardi 5 janvier à 14:00 ». */
    public const string DATE_TAKEN = '%s vient d’être pris. Choisissez une autre heure, le reste est gardé.';
    /** `%s` : le soin. */
    public const string SERVICE_IN_PACKAGE = '« %s » est compris dans votre forfait. Retirez-le ici, puis réservez-le avec votre forfait.';
    public const string LATE_REQUEST_FAILED = 'La demande n’a pas pu être envoyée. Vérifiez vos informations et l’heure choisie, puis réessayez.';
    public const string LATE_REQUEST_TAKEN = 'Cette heure n’est plus proposée. Choisissez-en une autre, s’il vous plaît.';
    public const string LATE_REQUEST_TOO_MANY = 'Vous avez déjà deux demandes en attente. Attendez une réponse, ou appelez l’institut.';
    public const string PACKAGE_FAILED = 'Le forfait n’a pas pu être réservé. Vérifiez vos informations et le créneau choisi.';
    public const string PACKAGE_TAKEN = 'Ce créneau ou ce forfait n’est plus disponible. Choisissez-en un autre.';
    public const string PACKAGE_SESSION_TAKEN = 'Ce créneau ou ce forfait n’est plus disponible. Rechargez la page et choisissez une autre heure.';
    public const string PACKAGE_SESSION_EXPIRED = 'Votre accès a expiré. Identifiez-vous à nouveau avec votre adresse e-mail.';
    public const string MOVE_INVALID = 'Cette nouvelle heure n’est pas valable. Choisissez-en une autre dans le calendrier.';
    public const string MOVE_TAKEN = 'Cette heure vient d’être prise. Choisissez-en une autre, s’il vous plaît.';
    public const string MOVE_PACKAGE_EXPIRED = 'Avec cette date, une séance tomberait après la fin de votre forfait. Choisissez une autre heure, ou appelez l’institut.';
    public const string MOVE_UNAVAILABLE = 'Ce rendez-vous ne peut plus être déplacé.';
    public const string SERVICE_CANCELLED = 'Votre soin a bien été annulé. Le reste de votre rendez-vous est maintenu.';
    public const string CANCEL_INVALID = 'Ce rendez-vous n’a pas pu être identifié. Rechargez « Mes rendez-vous », puis recommencez.';
    public const string CANCEL_UNAVAILABLE = 'Ce rendez-vous ne peut plus être modifié : il a déjà été annulé, ou il est passé.';
    public const string WITHDRAW_UNAVAILABLE = 'Cette demande a déjà reçu une réponse. Rechargez la page pour la voir.';
    public const string CODE_WRONG = 'Ce code n’est pas le bon. Vérifiez-le dans l’e-mail.';
    public const string CODE_EXPIRED = 'Ce code ne fonctionne plus. Demandez-en un nouveau.';
    public const string TOO_MANY_ATTEMPTS = 'Trop d’essais en peu de temps. Réessayez plus tard, ou appelez l’institut.';
    public const string CHANGES_TOO_MANY = 'Trop de changements en peu de temps. Réessayez dans une heure, ou appelez l’institut.';
    public const string CODE_UNAVAILABLE = 'Le code n’a pas pu être envoyé. Réessayez plus tard, ou appelez l’institut.';
    public const string PHONE_INVALID = 'Saisissez un numéro suisse ou international valide.';
    public const string EMAIL_INVALID = 'Saisissez une adresse e-mail valide.';
    public const string EMAIL_SAME = 'C’est déjà votre adresse.';
    public const string EMAIL_TAKEN = 'Cette adresse sert déjà à quelqu’un d’autre. Vérifiez-la, ou appelez l’institut.';
    public const string UNKNOWN_EMAIL = 'Aucun rendez-vous ne correspond à cette adresse. Elle est écrite dans l’e-mail de confirmation que vous avez reçu : recopiez-la telle quelle. Si vous n’avez pas encore de rendez-vous, prenez-en un.';
}
