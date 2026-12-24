import { lazy } from 'react'
import type { ClientLoaderFunctionArgs } from 'react-router'
import type { AdminServiceOption } from '@/components/admin/service-picker'
import type { EmailDelivery } from '@/lib/admin/emails'
import type { AppointmentMarkers } from '@/lib/admin/markers'
import { adminMeta } from '@/lib/admin/meta'
import type { AppointmentStatus } from '@/lib/admin/types'
import { adminGet } from '@/lib/api/admin'

const screen = () => import('@/screens/admin/appointment')

export const meta = () => adminMeta('Rendez-vous')

/** Ce que renvoie `GET /api/admin/appointments/:id`. */
export interface AppointmentResponse {
  appointment: {
    id: string
    serviceId: string
    customerId: string | null
    serviceNameSnapshot: string
    categoryName: string | null
    servicePriceCents: number
    startsAt: string
    status: AppointmentStatus
    customerFirstName: string | null
    customerLastName: string
    customerEmail: string | null
    customerPhone: string | null
    comment: string | null
    hasRealdeals: boolean
    customerNotes: {
      allergies: string | null
      preferences: string | null
      internalNote: string | null
    }
    markers: AppointmentMarkers
    package: {
      id: string
      name: string
      priceCents: number
      installmentCount: number
      sessionCount: number
      usedSessions: number
      carriesRevenue: boolean
    } | null
  }
  /** Les autres soins de la même visite, par heure, annulés compris. */
  visit: {
    id: string
    serviceLabel: string
    startsAt: string
    status: AppointmentStatus
  }[]
  /** Les soins proposés à la modification ; vide si le rendez-vous n'est plus confirmé. */
  services: AdminServiceOption[]
  /** Les cinq derniers messages de ce rendez-vous. */
  emailDeliveries: EmailDelivery[]
}

export const clientLoader = async ({ params }: ClientLoaderFunctionArgs) =>
  (
    await Promise.all([
      adminGet<AppointmentResponse>(
        `/api/admin/appointments/${encodeURIComponent(params.id ?? '')}`,
      ),
      screen(),
    ])
  )[0]

const Screen = lazy(screen)

export default function AdminRoute() {
  return <Screen />
}
