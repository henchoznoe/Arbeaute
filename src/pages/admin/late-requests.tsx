import { lazy } from 'react'
import { adminMeta } from '@/lib/admin/meta'
import { adminGet } from '@/lib/api/admin'

const screen = () => import('@/screens/admin/late-requests')

export const meta = () => adminMeta('Demandes de dernière minute')

/** Ce que renvoie `GET /api/admin/late-requests`. */
export interface LateRequestsResponse {
  now: string
  requests: {
    id: string
    requestedStartsAt: string
    /** Passé cet instant, la demande se clôt d'elle-même. */
    answerBy: string
    serviceNameSnapshot: string
    categoryName: string | null
    serviceDurationMinutes: number
    servicePriceCents: number
    hasRealdeals: boolean
    comment: string | null
    status: 'PENDING' | 'ACCEPTED' | 'DECLINED' | 'WITHDRAWN' | 'EXPIRED'
    customer: {
      id: string
      firstName: string | null
      lastName: string
      phone: string
    }
  }[]
}

export const clientLoader = async () => {
  const [data] = await Promise.all([
    adminGet<LateRequestsResponse>('/api/admin/late-requests'),
    screen(),
  ])
  return data
}

const Screen = lazy(screen)

export default function AdminRoute() {
  return <Screen />
}
