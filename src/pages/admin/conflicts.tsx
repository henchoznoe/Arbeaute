import { lazy } from 'react'
import { adminMeta } from '@/lib/admin/meta'
import { adminGet } from '@/lib/api/admin'

const screen = () => import('@/screens/admin/conflicts')

export const meta = () => adminMeta('Rendez-vous en même temps')

/** Ce que renvoie `GET /api/admin/conflicts`. */
export interface ConflictsResponse {
  groups: string[][]
  conflicts: { firstId: string; secondId: string; buffersOnly: boolean }[]
  appointments: {
    id: string
    startsAt: string
    endsAt: string
    customerFirstName: string | null
    customerLastName: string
    customerPhone: string | null
    serviceNameSnapshot: string
  }[]
}

export const clientLoader = async () => {
  const [data] = await Promise.all([
    adminGet<ConflictsResponse>('/api/admin/conflicts'),
    screen(),
  ])
  return data
}

const Screen = lazy(screen)

export default function AdminRoute() {
  return <Screen />
}
