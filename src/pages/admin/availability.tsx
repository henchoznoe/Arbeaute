import { lazy } from 'react'
import type { ClientLoaderFunctionArgs } from 'react-router'
import { adminMeta } from '@/lib/admin/meta'
import type { AvailabilityExceptionType } from '@/lib/admin/types'
import { adminGet } from '@/lib/api/admin'
import { query } from '@/lib/api/client'

const screen = () => import('@/screens/admin/availability')

export const meta = () => adminMeta('Horaires')

/** Ce que renvoie `GET /api/admin/availability?month=`. */
export interface AvailabilityResponse {
  today: string
  monthKey: string
  weekly: {
    id: string
    dayOfWeek: number
    startMinute: number
    endMinute: number
  }[]
  exceptions: {
    id: string
    groupId: string
    type: AvailabilityExceptionType
    startsAt: string
    endsAt: string
    label: string | null
  }[]
  /** Les soins à venir ; ceux d'une même venue partagent `visit`. */
  upcoming: { visit: string; startsAt: string; endsAt: string }[]
}

export const clientLoader = async ({ request }: ClientLoaderFunctionArgs) => {
  const month = new URL(request.url).searchParams.get('month')
  const [data] = await Promise.all([
    adminGet<AvailabilityResponse>(
      `/api/admin/availability${query({ month: month ?? undefined })}`,
    ),
    screen(),
  ])
  return data
}

const Screen = lazy(screen)

export default function AdminRoute() {
  return <Screen />
}
