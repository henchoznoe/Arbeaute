import { lazy } from 'react'
import type { ClientLoaderFunctionArgs } from 'react-router'
import { adminMeta } from '@/lib/admin/meta'
import type { AppointmentStatus } from '@/lib/admin/types'
import { adminGet } from '@/lib/api/admin'

const screen = () => import('@/screens/admin/customer-package')

export const meta = () => adminMeta('Forfait')

/** Ce que renvoie `GET /api/admin/customer-packages/:id`. */
export interface CustomerPackageResponse {
  now: string
  item: {
    id: string
    customerId: string
    packageNameSnapshot: string
    packagePriceCents: number
    sessionCountSnapshot: number
    installmentCount: number
    status: 'ACTIVE' | 'CANCELLED'
    expiresAt: string | null
    sessions: {
      id: string
      creditState: 'COUNTED' | 'DECISION_REQUIRED' | 'RETURNED'
      appointment: {
        id: string
        serviceNameSnapshot: string
        startsAt: string
        status: AppointmentStatus
      }
    }[]
    candidates: { id: string; serviceNameSnapshot: string; startsAt: string }[]
  }
}

export const clientLoader = async ({ params }: ClientLoaderFunctionArgs) =>
  (
    await Promise.all([
      adminGet<CustomerPackageResponse>(
        `/api/admin/customer-packages/${encodeURIComponent(params.id ?? '')}`,
      ),
      screen(),
    ])
  )[0]

const Screen = lazy(screen)

export default function AdminRoute() {
  return <Screen />
}
