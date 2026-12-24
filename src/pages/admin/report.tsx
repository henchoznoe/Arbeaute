import { lazy } from 'react'
import type { ClientLoaderFunctionArgs } from 'react-router'
import { adminMeta } from '@/lib/admin/meta'
import { adminGet } from '@/lib/api/admin'
import { query } from '@/lib/api/client'

const screen = () => import('@/screens/admin/report')

export const meta = () => adminMeta('Bilan')

interface ReportTotals {
  visits: number
  revenueCents: number
  workedMinutes: number
  absences: number
  people: number
  newPeople: number
  plannedVisits: number
  plannedCents: number
}

/** Ce que renvoie `GET /api/admin/report?period=`. */
export interface ReportResponse {
  period: string
  thisMonth: string
  totals: ReportTotals
  /** `null` pour une période en cours : la comparer serait trompeur. */
  previous: ReportTotals | null
  months: { month: string; revenueCents: number; plannedCents: number }[]
  services: { label: string; count: number; revenueCents: number }[]
  hours: {
    dayOfWeek: number
    hour: number
    openMinutes: number
    bookedMinutes: number
  }[]
}

export const clientLoader = async ({ request }: ClientLoaderFunctionArgs) => {
  const period = new URL(request.url).searchParams.get('period') ?? undefined
  const [data] = await Promise.all([
    adminGet<ReportResponse>(`/api/admin/report${query({ period })}`),
    screen(),
  ])
  return data
}

const Screen = lazy(screen)

export default function AdminRoute() {
  return <Screen />
}
