import { lazy } from 'react'
import { type ClientLoaderFunctionArgs, redirect } from 'react-router'
import { adminMeta } from '@/lib/admin/meta'
import { adminGet } from '@/lib/api/admin'
import type { DayAvailability } from '@/lib/reservation/availability'

const screen = () => import('@/screens/admin/appointment-reschedule')

export const meta = () => adminMeta('Déplacer le rendez-vous')

/** Ce que renvoie `GET /api/admin/appointments/:id/reschedule`. */
export interface RescheduleResponse {
  confirmed: true
  today: string
  from: string
  emailExpected: boolean
  appointment: {
    id: string
    startsAt: string
    endsAt: string
    customerFirstName: string | null
    customerLastName: string
    customerPhone: string | null
    serviceNameSnapshot: string
    serviceDurationMinutes: number
    servicePriceCents: number
    hasRealdeals: boolean
  }
  conflicts: {
    name: string
    startsAt: string
    endsAt: string
    buffersOnly: boolean
  }[]
  days: Record<string, DayAvailability>
}

export const clientLoader = async ({
  request,
  params,
}: ClientLoaderFunctionArgs) => {
  const id = encodeURIComponent(params.id ?? '')
  const [data] = await Promise.all([
    adminGet<RescheduleResponse | { confirmed: false }>(
      `/api/admin/appointments/${id}/reschedule${new URL(request.url).search}`,
    ),
    screen(),
  ])
  // Un rendez-vous annulé ou passé ne se déplace plus : retour à sa fiche.
  if (!data.confirmed) throw redirect(`/admin/appointments/${id}`)
  return data
}

const Screen = lazy(screen)

export default function AdminRoute() {
  return <Screen />
}
