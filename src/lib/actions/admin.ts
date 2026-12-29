import type { VisitScope } from '@/lib/admin/types'
import { apiSend } from '@/lib/api/client'

/**
 * Les écritures de l'administration, mêmes noms et mêmes retours que les
 * actions serveur de la version Next.js. La session et l'origine sont
 * contrôlées par l'API ; une panne réseau donne un message générique.
 */
interface ActionResult {
  ok: boolean
  message: string
}

const NETWORK_ERROR =
  'La connexion a été interrompue. Vérifiez le réseau, puis réessayez.'

const result = (response: Partial<ActionResult> | null): ActionResult =>
  response
    ? { ok: response.ok === true, message: response.message ?? '' }
    : { ok: false, message: NETWORK_ERROR }

export const loginAdmin = async (
  account: string,
  password: string,
): Promise<ActionResult> =>
  result(
    await apiSend<ActionResult>('/api/admin/session', { account, password }),
  )

export const logoutAdmin = async (): Promise<void> => {
  await apiSend('/api/admin/session', undefined, 'DELETE')
}

/**
 * `COMPLETED` n'est plus jamais écrit : un rendez-vous confirmé dont l'heure
 * est passée compte comme réalisé.
 */
export type AdminAppointmentStatusTarget = 'CONFIRMED' | 'NO_SHOW'

export const changeAdminAppointmentStatus = async (input: {
  appointmentId: string
  targetStatus: AdminAppointmentStatusTarget
  /** Sans portée, l'API n'agit que sur ce soin. */
  scope?: VisitScope
}): Promise<ActionResult> =>
  result(
    await apiSend<ActionResult>(
      `/api/admin/appointments/${encodeURIComponent(input.appointmentId)}/status`,
      { targetStatus: input.targetStatus, scope: input.scope },
    ),
  )

export const setAppointmentPrice = async (
  appointmentId: string,
  priceCents: number,
): Promise<ActionResult> =>
  result(
    await apiSend<ActionResult>(
      `/api/admin/appointments/${encodeURIComponent(appointmentId)}/price`,
      { priceCents },
    ),
  )

export const setAppointmentRealdeals = async (
  appointmentId: string,
  realdeals: boolean,
): Promise<ActionResult> =>
  result(
    await apiSend<ActionResult>(
      `/api/admin/appointments/${encodeURIComponent(appointmentId)}/realdeals`,
      { realdeals },
    ),
  )
