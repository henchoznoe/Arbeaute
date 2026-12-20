import type {
  AdminCustomerSearchPage,
  AdminSearchInput,
  AdminSearchPage,
} from '@/lib/admin/search'
import { apiSend, query } from '@/lib/api/client'

/**
 * Port de `lib/actions/admin-search.ts`, `admin-customers.ts` et des actions
 * de forfaits vendus : mêmes noms et mêmes retours que les actions serveur.
 */
const NETWORK_ERROR =
  'La connexion a été interrompue. Vérifiez le réseau, puis réessayez.'

interface ActionResult {
  ok: boolean
  message: string
}

export interface AdminSearchActionResult extends ActionResult {
  result?: AdminSearchPage
}

export interface AdminCustomerSearchActionResult extends ActionResult {
  result?: AdminCustomerSearchPage
}

const read = async <T extends ActionResult>(path: string): Promise<T> => {
  try {
    const response = await fetch(path, {
      headers: { Accept: 'application/json' },
      credentials: 'same-origin',
    })
    return (await response.json()) as T
  } catch {
    return { ok: false, message: NETWORK_ERROR } as T
  }
}

const send = async (path: string, body?: unknown): Promise<ActionResult> =>
  (await apiSend<ActionResult>(path, body)) ?? {
    ok: false,
    message: NETWORK_ERROR,
  }

export const searchAdminAppointments = (
  input: AdminSearchInput,
): Promise<AdminSearchActionResult> =>
  read(
    `/api/admin/search/appointments${query({ ...input, page: String(input.page) })}`,
  )

export const searchAdminCustomerPage = (input: {
  query: string
  page: number
}): Promise<AdminCustomerSearchActionResult> =>
  read(
    `/api/admin/search/customers${query({ query: input.query, page: String(input.page) })}`,
  )

export const saveAdminCustomerProfile = ({
  customerId,
  ...input
}: {
  customerId: string
  firstName?: string
  lastName: string
  email: string
  phone: string
  internalNote?: string
  preferences?: string
}): Promise<ActionResult> =>
  send(`/api/admin/customers/${encodeURIComponent(customerId)}`, input)

export const openCustomerPackage = async (input: {
  customerId: string
  packageId: string
  installmentCount: number
}): Promise<ActionResult & { id?: string }> =>
  (await apiSend<ActionResult & { id?: string }>(
    `/api/admin/customers/${encodeURIComponent(input.customerId)}/packages`,
    { packageId: input.packageId, installmentCount: input.installmentCount },
  )) ?? { ok: false, message: NETWORK_ERROR }

const packagePath = (id: string, action: string) =>
  `/api/admin/customer-packages/${encodeURIComponent(id)}/${action}`

const sessionPath = (id: string, action: string) =>
  `/api/admin/package-sessions/${encodeURIComponent(id)}/${action}`

export const updateCustomerPackageInstallments = (
  id: string,
  installmentCount: number,
) => send(packagePath(id, 'installments'), { installmentCount })

export const extendCustomerPackage = (id: string, expiresOn: string) =>
  send(packagePath(id, 'extend'), { expiresOn })

export const cancelCustomerPackage = (id: string) =>
  send(packagePath(id, 'cancel'))

export const attachAppointmentsToPackage = (
  id: string,
  appointmentIds: string[],
) => send(packagePath(id, 'attach'), { appointmentIds })

export const decidePackageCredit = (
  sessionId: string,
  decision: 'COUNTED' | 'RETURNED',
) => send(sessionPath(sessionId, 'decision'), { decision })

export const detachAppointmentFromPackage = (sessionId: string) =>
  send(sessionPath(sessionId, 'detach'))
