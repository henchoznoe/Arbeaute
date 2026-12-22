import { lazy } from 'react'
import type { ClientLoaderFunctionArgs } from 'react-router'
import type { ActivityRow, ActivityTopic } from '@/lib/admin/activity'
import { adminMeta } from '@/lib/admin/meta'
import { adminGet } from '@/lib/api/admin'

const screen = () => import('@/screens/admin/activity')

export const meta = () => adminMeta('Historique')

/** Ce que renvoie `GET /api/admin/activity?topic=&page=`. */
export interface ActivityResponse {
  topic: ActivityTopic
  rows: ActivityRow[]
  page: number
  totalPages: number
  totalCount: number
}

export const clientLoader = async ({ request }: ClientLoaderFunctionArgs) =>
  (
    await Promise.all([
      adminGet<ActivityResponse>(
        `/api/admin/activity${new URL(request.url).search}`,
      ),
      screen(),
    ])
  )[0]

const Screen = lazy(screen)

export default function AdminRoute() {
  return <Screen />
}
