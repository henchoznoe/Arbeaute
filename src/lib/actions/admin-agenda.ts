import { apiSend } from '@/lib/api/client'

/**
 * Port des actions serveur de `lib/actions/admin-agenda.ts` : mêmes noms,
 * mêmes entrées, mêmes retours. L'API contrôle la session, l'origine et
 * chaque champ ; une panne réseau donne un message générique.
 */
const NETWORK_ERROR =
  'La connexion a été interrompue. Vérifiez le réseau, puis réessayez.'

export interface AdminAppointmentFormInput {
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
  occupiedStartsAtTime: string
  occupiedEndsAtTime: string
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

export interface AdminCustomerOption {
  id: string
  firstName: string | null
  lastName: string
  email: string
  phone: string
}

interface AdminCustomerSearchResult {
  ok: boolean
  message: string
  customers: AdminCustomerOption[]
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

export const cancelAdminAppointment = async (
  appointmentId: string,
): Promise<AdminAppointmentResult> =>
  orNetworkError(
    await apiSend<AdminAppointmentResult>(
      `/api/admin/appointments/${encodeURIComponent(appointmentId)}/cancel`,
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

export const searchAdminCustomers = async (
  query: string,
): Promise<AdminCustomerSearchResult> => {
  try {
    const response = await fetch(
      `/api/admin/customers/search?q=${encodeURIComponent(query)}`,
      { headers: { Accept: 'application/json' }, credentials: 'same-origin' },
    )
    return (await response.json()) as AdminCustomerSearchResult
  } catch {
    return { ok: false, message: NETWORK_ERROR, customers: [] }
  }
}

export const moveAdminAppointment = async (input: {
  appointmentId: string
  expectedStartsAt: string
  startsAt: string
}): Promise<{ ok: boolean; message: string }> =>
  orNetworkError(
    await apiSend<{ ok: boolean; message: string }>(
      `/api/admin/appointments/${encodeURIComponent(input.appointmentId)}/move`,
      { expectedStartsAt: input.expectedStartsAt, startsAt: input.startsAt },
    ),
  )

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

const availabilityResult = (
  result: AvailabilityResult | null,
): AvailabilityResult => result ?? { ok: false, error: 'network' }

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
