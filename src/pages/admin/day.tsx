import { lazy } from 'react'
import type { ClientLoaderFunctionArgs } from 'react-router'
import { adminMeta } from '@/lib/admin/meta'
import { adminGet } from '@/lib/api/admin'
import { query } from '@/lib/api/client'

const screen = () => import('@/screens/admin/day')

export const meta = () => adminMeta('Prévenir une journée')

/** Ce que renvoie `GET /api/admin/day?date=`. */
export interface DayResponse {
  today: string
  date: string
  emailsEnabled: boolean
  visits: {
    /** Le premier soin de la visite. */
    id: string
    startsAt: string
    name: string
    hasEmail: boolean
    serviceLabels: string[]
  }[]
}

export const clientLoader = async ({ request }: ClientLoaderFunctionArgs) => {
  const date = new URL(request.url).searchParams.get('date') ?? undefined
  const [data] = await Promise.all([
    adminGet<DayResponse>(`/api/admin/day${query({ date })}`),
    screen(),
  ])
  return data
}

const Screen = lazy(screen)

export default function AdminRoute() {
  return <Screen />
}
