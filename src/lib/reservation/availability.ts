/**
 * Formes des créneaux renvoyés par l'API (api/src/Reservation/Availability),
 * identiques à celles du moteur de la version Next.js. Le calcul, lui, se fait
 * côté serveur : rien ici ne doit décider qu'une heure est libre.
 */
interface AvailableSlot {
  startsAt: string
  label: string
  /** `ON_REQUEST` : libre, mais trop proche pour être réservée en ligne. */
  state: 'OPEN' | 'ON_REQUEST'
  /** L'heure touche un autre rendez-vous : elle ne laisse pas de trou. */
  suggested?: true
}

export type AvailabilityDayState =
  'AVAILABLE' | 'ON_REQUEST' | 'FULL' | 'CLOSED'

export interface DayAvailability {
  state: AvailabilityDayState
  slots: AvailableSlot[]
}

export interface NextAvailableSlot {
  dateKey: string
  slot: AvailableSlot
}
