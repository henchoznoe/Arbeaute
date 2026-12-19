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

export interface MutationResult {
  ok: boolean
  message: string
  calendar?: string
  /** Adresse prévenue, ou `null` si rien ne part. */
  notifiedEmail?: string | null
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

/** Calendrier de déplacement : heures réservables seulement. */
export const getCustomerMoveWeekAvailability = async (
  appointmentId: string,
  fromDateKey: string,
): Promise<Record<string, DayAvailability>> =>
  (
    await apiGet<{ days: Record<string, DayAvailability> }>(
      `/api/me/appointments/${encodeURIComponent(appointmentId)}/availability${query({ from: fromDateKey })}`,
    )
  )?.days ?? {}

export const getNextCustomerMoveAvailableSlot = async (
  appointmentId: string,
  fromDateKey: string,
): Promise<NextAvailableSlot | null> =>
  (
    await apiGet<{ next: NextAvailableSlot | null }>(
      `/api/me/appointments/${encodeURIComponent(appointmentId)}/next${query({ from: fromDateKey })}`,
    )
  )?.next ?? null

const appointmentIdOf = (input: unknown): string =>
  typeof input === 'object' &&
  input !== null &&
  'appointmentId' in input &&
  typeof input.appointmentId === 'string'
    ? input.appointmentId
    : ''

export const moveCustomerAppointment = async (
  input: unknown,
): Promise<MutationResult> => {
  const startsAt =
    typeof input === 'object' && input !== null && 'startsAt' in input
      ? input.startsAt
      : undefined
  return (
    (await apiSend<MutationResult>(
      `/api/me/appointments/${encodeURIComponent(appointmentIdOf(input))}/move`,
      { startsAt },
    )) ??
    offline(
      'Le déplacement n’a pas pu être envoyé. Vérifiez votre connexion internet, puis réessayez.',
    )
  )
}

export const cancelCustomerAppointment = async (
  input: unknown,
): Promise<MutationResult> =>
  (await apiSend<MutationResult>(
    `/api/me/appointments/${encodeURIComponent(appointmentIdOf(input))}/cancel`,
  )) ??
  offline(
    'L’annulation n’a pas pu être envoyée. Vérifiez votre connexion internet, puis réessayez.',
  )

/**
 * Ouvre « Mes rendez-vous » avec l'adresse seule. Comme l'action serveur, on
 * revient sur la page, avec `?error=invalid` si l'adresse est inconnue.
 */
export const identifyCustomer = async (formData: FormData): Promise<void> => {
  const result = await apiSend<{ ok: boolean }>('/api/session', {
    email: formData.get('email'),
    website: formData.get('website') ?? '',
  })
  window.location.assign(
    result?.ok ? '/mes-rendez-vous' : '/mes-rendez-vous?error=invalid',
  )
}

export const logoutCustomer = async (): Promise<void> => {
  await apiSend('/api/session', undefined, 'DELETE')
  window.location.assign('/mes-rendez-vous')
}
