import { lazy } from 'react'
import type { ClientLoaderFunctionArgs } from 'react-router'
import type { AdminServiceOption } from '@/components/admin/service-picker'
import { adminMeta } from '@/lib/admin/meta'
import { adminGet } from '@/lib/api/admin'

const screen = () => import('@/screens/admin/appointment-new')

export const meta = () => adminMeta('Nouveau rendez-vous')

/** Ce que renvoie `GET /api/admin/appointment-form`. */
export interface NewAppointmentResponse {
  mode: 'empty' | 'duplicate' | 'customer' | 'package'
  date: string
  time: string
  services: AdminServiceOption[]
  package: { id: string; name: string; remainingCredits: number } | null
  appointment: {
    serviceId: string | null
    customerPackageId: string | null
    hasRealdeals: boolean
    packageName: string | null
    remainingPackageCredits: number | null
    date: string
    time: string
    firstName?: string | null
    lastName?: string | null
    email?: string | null
    phone?: string | null
  }
}

export const clientLoader = async ({ request }: ClientLoaderFunctionArgs) => {
  const [data] = await Promise.all([
    adminGet<NewAppointmentResponse>(
      `/api/admin/appointment-form${new URL(request.url).search}`,
    ),
    screen(),
  ])
  return data
}

const Screen = lazy(screen)

export default function AdminRoute() {
  return <Screen />
}
