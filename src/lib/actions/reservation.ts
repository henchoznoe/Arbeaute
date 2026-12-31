import { track } from '@/lib/analytics'
import { bookingOutcome } from '@/lib/analytics/booking'
import { apiGet, apiRead, apiSend, query } from '@/lib/api/client'
import { countBooking } from '@/lib/api/visits'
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
    | 'TOO_MANY'
    | 'UNKNOWN'
  redirectPath?: string
  /** Place, dans l'envoi, de la date en cause ; absente si elle n'est pas connue. */
  visitIndex?: number
  /** Le soin compris dans un forfait. */
  serviceId?: string
  booking?: {
    /** Triées par heure. */
    visits: {
      dateLabel: string
      startsAt: string
      endsAt: string
      priceLabel: string
      services: {
        serviceId: string
        serviceLabel: string
        timeLabel: string
        priceLabel: string
      }[]
    }[]
    calendar: string
    /** Adresse à laquelle la confirmation part, `null` si aucun envoi n'a lieu. */
    confirmationEmailTo: string | null
  }
}

/** Minutes entre le début de la visite et celui de chaque soin, et durée totale. */
export interface VisitTimings {
  offsets: number[]
  durationMinutes: number
}

export interface MutationResult {
  ok: boolean
  message: string
  calendar?: string
  /** Adresse prévenue, ou `null` si rien ne part. */
  notifiedEmail?: string | null
}

const offline = (message: string) => ({ ok: false, message }) as const

/**
 * Trois semaines autour de `fromDateKey`, en un seul aller-retour. `null` : pas
 * de réponse, ce qui ne dit rien des heures libres.
 */
export const getPublicWeekAvailability = async (
  params: Record<string, string>,
  fromDateKey: string,
): Promise<{
  days: Record<string, DayAvailability>
  visit: VisitTimings | null
} | null> => {
  const loaded = await apiGet<{
    days: Record<string, DayAvailability>
    visit?: VisitTimings
  }>(`/api/availability${query({ ...params, from: fromDateKey })}`)
  return loaded && { days: loaded.days, visit: loaded.visit ?? null }
}

/** `null` : rien de libre ; `undefined` : pas de réponse. */
export const getNextPublicAvailableSlot = async (
  params: Record<string, string>,
  fromDateKey: string,
): Promise<NextAvailableSlot | null | undefined> =>
  (
    await apiGet<{ next: NextAvailableSlot | null }>(
      `/api/availability/next${query({ ...params, from: fromDateKey })}`,
    )
  )?.next

/** Ne renvoie qu'un booléen ; « inconnu » au moindre doute, jamais bloquant. */
export const lookupCustomerByEmail = async (
  value: unknown,
): Promise<{ known: boolean }> =>
  (await apiSend<{ known: boolean }>('/api/customers/lookup', {
    email: value,
  })) ?? { known: false }

export const createPublicBooking = async (
  input: unknown,
): Promise<BookingResult> => {
  const result = await apiSend<BookingResult>('/api/bookings', input)
  if (result?.ok) countBooking()
  track(...bookingOutcome('soin', result))
  return (
    result ?? {
      ...offline(
        'La réservation n’a pas pu être envoyée. Vérifiez votre connexion internet, puis réessayez.',
      ),
      reason: 'UNKNOWN',
    }
  )
}

/** Session fermée, ou rendez-vous qui ne se déplace plus : le message le dit. */
interface MoveRefusal {
  refused: string
}

const readForMove = async <T>(
  path: string,
): Promise<T | MoveRefusal | undefined> => {
  const read = await apiRead<T>(path)
  if (read.ok) return read.data
  return (read.status === 401 || read.status === 409) && read.message
    ? { refused: read.message }
    : undefined
}

/** Calendrier de déplacement : heures réservables seulement ; `undefined` : pas de réponse. */
export const getCustomerMoveWeekAvailability = (
  appointmentId: string,
  fromDateKey: string,
) =>
  readForMove<{ days: Record<string, DayAvailability> }>(
    `/api/me/appointments/${encodeURIComponent(appointmentId)}/availability${query({ from: fromDateKey })}`,
  )

export const getNextCustomerMoveAvailableSlot = (
  appointmentId: string,
  fromDateKey: string,
) =>
  readForMove<{ next: NextAvailableSlot | null }>(
    `/api/me/appointments/${encodeURIComponent(appointmentId)}/next${query({ from: fromDateKey })}`,
  )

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
  const result = await apiSend<MutationResult>(
    `/api/me/appointments/${encodeURIComponent(appointmentIdOf(input))}/move`,
    { startsAt },
  )
  if (result?.ok) track('rendez_vous_deplace')
  return (
    result ??
    offline(
      'Le déplacement n’a pas pu être envoyé. Vérifiez votre connexion internet, puis réessayez.',
    )
  )
}

export const cancelCustomerAppointment = async (
  input: unknown,
): Promise<MutationResult> => {
  const wholeVisit =
    typeof input === 'object' &&
    input !== null &&
    'scope' in input &&
    input.scope === 'visit'
  const result = await apiSend<MutationResult>(
    `/api/me/appointments/${encodeURIComponent(appointmentIdOf(input))}/cancel`,
    wholeVisit ? { scope: 'visit' } : undefined,
  )
  if (result?.ok) track('rendez_vous_annule')
  return (
    result ??
    offline(
      'L’annulation n’a pas pu être envoyée. Vérifiez votre connexion internet, puis réessayez.',
    )
  )
}

interface SignInResult {
  ok: boolean
  message: string
}

const signInResult = (result: Partial<SignInResult> | null): SignInResult => ({
  ok: result?.ok === true,
  message:
    result?.message ??
    'La connexion a été interrompue. Vérifiez le réseau, puis réessayez.',
})

/** Envoie à cette adresse le code qui ouvre « Mes rendez-vous ». */
export const requestSignInCode = async (
  email: string,
  website: string,
): Promise<SignInResult> => {
  const result = signInResult(
    await apiSend<Partial<SignInResult>>('/api/session/code', {
      email,
      website,
    }),
  )
  if (result.ok) track('connexion_code_demande')
  return result
}

export const signInWithCode = async (
  email: string,
  code: string,
): Promise<SignInResult> => {
  const result = signInResult(
    await apiSend<Partial<SignInResult>>('/api/session', { email, code }),
  )
  if (result.ok) track('connexion_reussie')
  return result
}

export const logoutCustomer = async (): Promise<void> => {
  await apiSend('/api/session', undefined, 'DELETE')
  window.location.assign('/mes-rendez-vous')
}
