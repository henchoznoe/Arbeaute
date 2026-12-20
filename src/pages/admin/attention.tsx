import { lazy } from 'react'
import { adminMeta } from '@/lib/admin/meta'
import { adminGet } from '@/lib/api/admin'

const screen = () => import('@/screens/admin/attention')

export const meta = () => adminMeta('À traiter')

/** Ce que renvoie `GET /api/admin/session` : ce qui attend Arzu. */
export interface AttentionResponse {
  attention: {
    pendingRequestCount: number
    conflictGroupCount: number
    conflictAppointmentCount: number
    packageCreditCount: number
    totalCount: number
  }
}

export const clientLoader = async () => {
  const [data] = await Promise.all([
    adminGet<AttentionResponse>('/api/admin/session'),
    screen(),
  ])
  return data
}

const Screen = lazy(screen)

export default function AdminRoute() {
  return <Screen />
}
