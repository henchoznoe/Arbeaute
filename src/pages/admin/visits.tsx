import { lazy } from 'react'
import type { ClientLoaderFunctionArgs } from 'react-router'
import { adminMeta } from '@/lib/admin/meta'
import { adminGet } from '@/lib/api/admin'
import { query } from '@/lib/api/client'

const screen = () => import('@/screens/admin/visits')

export const meta = () => adminMeta('Visites du site')

/** Ce que renvoie `GET /api/admin/visits?period=`. */
export interface VisitsResponse {
  period: string
  thisMonth: string
  /** Le premier jour compté ; `null` si rien ne l'a encore été. */
  firstDay: string | null
  sources: { source: string; arrivals: number; bookings: number }[]
  pages: { path: string; total: number }[]
}

export const clientLoader = async ({ request }: ClientLoaderFunctionArgs) => {
  const period = new URL(request.url).searchParams.get('period') ?? undefined
  const [data] = await Promise.all([
    adminGet<VisitsResponse>(`/api/admin/visits${query({ period })}`),
    screen(),
  ])
  return data
}

const Screen = lazy(screen)

export default function AdminRoute() {
  return <Screen />
}
