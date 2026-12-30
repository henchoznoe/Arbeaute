import type { VisitScope } from '@/lib/admin/types'
import { adminGet } from '@/lib/api/admin'
import { apiSend, query } from '@/lib/api/client'
import type { DayAvailability } from '@/lib/reservation/availability'

/**
 * Port des actions serveur de `lib/actions/admin-agenda.ts` : mêmes noms,
 * mêmes entrées, mêmes retours. L'API contrôle la session, l'origine et
 * chaque champ ; une panne réseau donne un message générique.
 */
const NETWORK_ERROR =
  'La connexion a été interrompue. Vérifiez le réseau, puis réessayez.'

interface AdminAppointmentFormInput {
  appointmentId?: string
  customerPackageId?: string
  hasRealdeals?: boolean
  serviceId: string
  date: string
  time: string
  firstName?: string
  lastName: string
  email: string
  phone: string
  comment?: string
  /** Un prix convenu ; sans lui, celui du catalogue. */
  priceCents?: number
  /** Les soins qui suivent le premier, à la création. */
  extraServices?: {
    serviceId: string
    hasRealdeals: boolean
    priceCents?: number
  }[]
  acknowledgeOutsideHours?: boolean
  acknowledgeOverlap?: boolean
}

export interface AdminAppointmentResult {
  ok: boolean
  message: string
  appointmentId?: string
  needsOutsideHoursConfirmation?: boolean
  needsOverlapConfirmation?: boolean
}

export interface AdminAppointmentSeriesFormInput
  extends Omit<AdminAppointmentFormInput, 'appointmentId'> {
  occurrenceCount: number
  intervalWeeks: number
}

interface AdminAppointmentSeriesOccurrence {
  index: number
  date: string
  time: string
  endsAtTime: string
  conflictTime: string | null
  outsidePublicHours: boolean
}

export interface AdminAppointmentSeriesPreview {
  occurrences: AdminAppointmentSeriesOccurrence[]
  conflictCount: number
  outsidePublicHoursCount: number
}

interface AdminAppointmentSeriesResult extends AdminAppointmentResult {
  preview?: AdminAppointmentSeriesPreview
}

const orNetworkError = <T extends { ok: boolean; message: string }>(
  result: T | null,
): T => result ?? ({ ok: false, message: NETWORK_ERROR } as T)

export const saveAdminAppointment = async ({
  appointmentId,
  ...input
}: AdminAppointmentFormInput): Promise<AdminAppointmentResult> =>
  orNetworkError(
    await apiSend<AdminAppointmentResult>(
      appointmentId
        ? `/api/admin/appointments/${encodeURIComponent(appointmentId)}`
        : '/api/admin/appointments',
      input,
    ),
  )

/** Sans portée, l'API n'annule que ce soin. */
export const cancelAdminAppointment = async (
  appointmentId: string,
  scope?: VisitScope,
): Promise<AdminAppointmentResult> =>
  orNetworkError(
    await apiSend<AdminAppointmentResult>(
      `/api/admin/appointments/${encodeURIComponent(appointmentId)}/cancel`,
      { scope },
    ),
  )

export const previewAdminAppointmentSeries = async (
  input: AdminAppointmentSeriesFormInput,
): Promise<AdminAppointmentSeriesResult> =>
  orNetworkError(
    await apiSend<AdminAppointmentSeriesResult>(
      '/api/admin/appointment-series/preview',
      input,
    ),
  )

export const createAdminAppointmentSeries = async (
  input: AdminAppointmentSeriesFormInput,
): Promise<AdminAppointmentSeriesResult> =>
  orNetworkError(
    await apiSend<AdminAppointmentSeriesResult>(
      '/api/admin/appointment-series',
      input,
    ),
  )

/** Sept jours d'heures libres à partir de `date`, sans délai ni horizon. */
export const loadFreeHours = ({
  serviceIds: [serviceId, ...others],
  date,
}: {
  serviceIds: string[]
  date: string
}): Promise<{ from: string; days: Record<string, DayAvailability> }> =>
  adminGet(
    `/api/admin/free-hours${query({ serviceId, date, with: others.length ? others.join(',') : undefined })}`,
  )

export const moveAdminAppointment = async (input: {
  appointmentId: string
  expectedStartsAt: string
  startsAt: string
  scope?: VisitScope
}): Promise<{ ok: boolean; message: string }> =>
  orNetworkError(
    await apiSend<{ ok: boolean; message: string }>(
      `/api/admin/appointments/${encodeURIComponent(input.appointmentId)}/move`,
      {
        expectedStartsAt: input.expectedStartsAt,
        startsAt: input.startsAt,
        scope: input.scope,
      },
    ),
  )

export interface DayMessageResult {
  ok: boolean
  message: string
  /** Les personnes à qui aucun e-mail ne part. */
  toCall?: { name: string; phone: string | null }[]
}

export const sendDayMessage = async (input: {
  date: string
  action: 'cancel' | 'write'
  appointmentIds: string[]
  message: string
  closeDay: boolean
}): Promise<DayMessageResult> =>
  orNetworkError(await apiSend<DayMessageResult>('/api/admin/day', input))

export const acceptLateRequest = async (input: {
  requestId: string
}): Promise<{ ok: boolean; message: string }> =>
  orNetworkError(
    await apiSend<{ ok: boolean; message: string }>(
      `/api/admin/late-requests/${encodeURIComponent(input.requestId)}/accept`,
    ),
  )

export const declineLateRequest = async (input: {
  requestId: string
  declineReason?: string
}): Promise<{ ok: boolean; message: string }> =>
  orNetworkError(
    await apiSend<{ ok: boolean; message: string }>(
      `/api/admin/late-requests/${encodeURIComponent(input.requestId)}/decline`,
      { declineReason: input.declineReason ?? '' },
    ),
  )

/**
 * Les horaires. Un refus rend le code d'erreur que l'écran « Horaires »
 * traduit, comme le paramètre `?error=` de la version Next.js.
 */
interface AvailabilityResult {
  ok: boolean
  error?: string
}

/** Une panne n'a pas de code : sans celui-ci, l'écran accuserait la saisie. */
const availabilityResult = (
  result: AvailabilityResult | null,
): AvailabilityResult =>
  !result
    ? { ok: false, error: 'network' }
    : result.ok || result.error
      ? result
      : { ok: false, error: 'failed' }

export const createWeeklyAvailability = async (input: {
  dayOfWeek: number
  startTime: string
  endTime: string
}): Promise<AvailabilityResult> =>
  availabilityResult(
    await apiSend<AvailabilityResult>('/api/admin/weekly-availability', input),
  )

export const deleteWeeklyAvailability = async (
  id: string,
): Promise<AvailabilityResult> =>
  availabilityResult(
    await apiSend<AvailabilityResult>(
      `/api/admin/weekly-availability/${encodeURIComponent(id)}`,
      undefined,
      'DELETE',
    ),
  )

export const createAvailabilityException = async (
  formData: FormData,
): Promise<AvailabilityResult> =>
  availabilityResult(
    await apiSend<AvailabilityResult>(
      '/api/admin/availability-exceptions',
      Object.fromEntries(
        [...formData.entries()].filter(
          (entry): entry is [string, string] => typeof entry[1] === 'string',
        ),
      ),
    ),
  )

export const deleteAvailabilityExceptionGroup = async (
  groupId: string,
): Promise<{ ok: boolean; message: string }> =>
  orNetworkError(
    await apiSend<{ ok: boolean; message: string }>(
      `/api/admin/availability-exception-groups/${encodeURIComponent(groupId)}`,
      undefined,
      'DELETE',
    ),
  )
