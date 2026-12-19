/**
 * Constantes du navigateur. Les réglages de réservation (délai, horizon,
 * espacement) vivent côté serveur et arrivent par l'API.
 */
export const RESERVATION_TIME_ZONE = 'Europe/Zurich'
/** Règle publique stable : un rendez-vous reste modifiable jusqu'à 24 h avant. */
export const CUSTOMER_CHANGE_CUTOFF_HOURS = 24
