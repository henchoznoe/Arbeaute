import { lazy } from 'react'
import type { ClientLoaderFunctionArgs } from 'react-router'
import type { EmailDelivery } from '@/lib/admin/emails'
import { adminMeta } from '@/lib/admin/meta'
import type { AdminCustomer } from '@/lib/admin/search'
import type { AppointmentStatus } from '@/lib/admin/types'
import { adminGet } from '@/lib/api/admin'

const screen = () => import('@/screens/admin/customer')

export const meta = () => adminMeta('Client')

type ProfileAppointment = {
  id: string
  startsAt: string
  endsAt: string
  serviceNameSnapshot: string
  servicePriceCents: number
  hasRealdeals: boolean
  status: AppointmentStatus
  source: 'PUBLIC' | 'ADMIN'
  customerEmail: string | null
  service: { category: { name: string } | null }
  packageSession: {
    customerPackage: {
      packageNameSnapshot: string
      packagePriceCents: number
      installmentCount: number
      revenueAppointmentId: string | null
    }
  } | null
}

/** Ce que renvoie `GET /api/admin/customers/:id`. */
export interface CustomerResponse {
  profile: {
    customer: AdminCustomer
    upcoming: ProfileAppointment[]
    history: ProfileAppointment[]
    statusCounts: Record<AppointmentStatus, number>
    totalAppointments: number
    totalVisits: number
    usualServiceLabel: string | null
  }
  customerPackages: {
    id: string
    packageNameSnapshot: string
    sessionCountSnapshot: number
    usedSessions: number
  }[]
  packageTemplates: { id: string; name: string }[]
  emails: EmailDelivery[]
  /** Même nom ou même numéro : peut-être la même personne. */
  lookalikes: { id: string; name: string; email: string; phone: string }[]
}

export const clientLoader = async ({ params }: ClientLoaderFunctionArgs) =>
  (
    await Promise.all([
      adminGet<CustomerResponse>(
        `/api/admin/customers/${encodeURIComponent(params.id ?? '')}`,
      ),
      screen(),
    ])
  )[0]

const Screen = lazy(screen)

export default function AdminRoute() {
  return <Screen />
}
