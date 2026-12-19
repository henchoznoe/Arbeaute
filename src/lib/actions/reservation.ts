import { apiGet, apiSend, query } from '@/lib/api/client'
import type {
  DayAvailability,
  NextAvailableSlot,
} from '@/lib/reservation/availability'

/**
 * Mêmes noms et mêmes formes que les actions serveur de la version Next.js
 * (`lib/actions/reservation.ts`) : les écrans du tunnel n'ont changé que de
 * transport. La logique — créneaux, limites, verrou — est dans l'API PHP.
 */

export interface BookingResult {
  ok: boolean
  message: string
  reason?:
    | 'INVALID_CUSTOMER'
    | 'SLOT_CONFLICT'
    | 'PACKAGE_AVAILABLE'
    | 'UNKNOWN'
  redirectPath?: string
  appointment?: {
    serviceLabel: string
    dateLabel: string
    priceLabel: string
    startsAt: string
    endsAt: string
    calendar: string
    /** Adresse à laquelle la confirmation part, `null` si aucun envoi n'a lieu. */
    confirmationEmailTo: string | null
  }
}

const offline = (message: string) => ({ ok: false, message }) as const

/** Trois semaines autour de `fromDateKey`, en un seul aller-retour. */
export const getPublicWeekAvailability = async (
  serviceId: string,
  fromDateKey: string,
  withRealdeals = false,
): Promise<Record<string, DayAvailability>> =>
  (
    await apiGet<{ days: Record<string, DayAvailability> }>(
      `/api/availability${query({ serviceId, from: fromDateKey, realdeals: withRealdeals })}`,
    )
  )?.days ?? {}

export const getNextPublicAvailableSlot = async (
  serviceId: string,
  fromDateKey: string,
  withRealdeals = false,
): Promise<NextAvailableSlot | null> =>
  (
    await apiGet<{ next: NextAvailableSlot | null }>(
      `/api/availability/next${query({ serviceId, from: fromDateKey, realdeals: withRealdeals })}`,
    )
  )?.next ?? null

/** Ne renvoie qu'un booléen ; « inconnu » au moindre doute, jamais bloquant. */
export const lookupCustomerByEmail = async (
  value: unknown,
): Promise<{ known: boolean }> =>
  (await apiSend<{ known: boolean }>('/api/customers/lookup', {
    email: value,
  })) ?? { known: false }

export const createPublicAppointment = async (
  input: unknown,
): Promise<BookingResult> =>
  (await apiSend<BookingResult>('/api/bookings', input)) ?? {
    ...offline(
      'La réservation n’a pas pu être envoyée. Vérifiez votre connexion internet, puis réessayez.',
    ),
    reason: 'UNKNOWN',
  }
