import { lazy } from 'react'
import { adminMeta } from '@/lib/admin/meta'
import { adminGet } from '@/lib/api/admin'

const screen = () => import('@/screens/admin/settings-agenda')

export const meta = () => adminMeta('Jours de l’agenda')

/** Ce que renvoie `GET /api/admin/settings/agenda`. */
export interface AgendaSettingsResponse {
  visibleDays: number[]
}

export const clientLoader = async () =>
  (
    await Promise.all([
      adminGet<AgendaSettingsResponse>('/api/admin/settings/agenda'),
      screen(),
    ])
  )[0]

const Screen = lazy(screen)

export default function AdminRoute() {
  return <Screen />
}
