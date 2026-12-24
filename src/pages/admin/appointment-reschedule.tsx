import { lazy } from 'react'
import { type ClientLoaderFunctionArgs, redirect } from 'react-router'
import { adminMeta } from '@/lib/admin/meta'
import type { VisitScope } from '@/lib/admin/types'
import { adminGet } from '@/lib/api/admin'
import { query } from '@/lib/api/client'
import type { DayAvailability } from '@/lib/reservation/availability'
import type { AppointmentResponse } from '@/pages/admin/appointment'

const screen = () => import('@/screens/admin/appointment-reschedule')

export const meta = () => adminMeta('Déplacer le rendez-vous')

/** Ce que renvoie `GET /api/admin/appointments/:id/reschedule`. */
interface RescheduleResponse {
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
  /** L'heure d'arrivée ; celle du soin quand lui seul se déplace. */
  visitStartsAt: string
  conflicts: {
    name: string
    startsAt: string
    endsAt: string
    buffersOnly: boolean
  }[]
  days: Record<string, DayAvailability>
}

export type RescheduleData = RescheduleResponse & {
  scope: VisitScope
  /** Les autres soins confirmés de la visite, par heure ; vide pour un soin seul. */
  others: AppointmentResponse['visit']
}

export const clientLoader = async ({
  request,
  params,
}: ClientLoaderFunctionArgs): Promise<RescheduleData> => {
  const id = encodeURIComponent(params.id ?? '')
  const search = new URL(request.url).searchParams
  // Toute la visite par défaut ; pour un soin seul, les deux portées se valent.
  const scope = search.get('scope') === 'service' ? 'service' : 'visit'
  const [data, { visit }] = await Promise.all([
    adminGet<RescheduleResponse | { confirmed: false }>(
      `/api/admin/appointments/${id}/reschedule${query({ date: search.get('date') ?? undefined, scope })}`,
    ),
    adminGet<AppointmentResponse>(`/api/admin/appointments/${id}`),
    screen(),
  ])
  // Un rendez-vous annulé ou passé ne se déplace plus : retour à sa fiche.
  if (!data.confirmed) throw redirect(`/admin/appointments/${id}`)
  return {
    ...data,
    scope,
    others: visit.filter(service => service.status === 'CONFIRMED'),
  }
}

const Screen = lazy(screen)

export default function AdminRoute() {
  return <Screen />
}
