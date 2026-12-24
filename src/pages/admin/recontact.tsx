import { lazy } from 'react'
import { adminMeta } from '@/lib/admin/meta'
import { adminGet } from '@/lib/api/admin'

const screen = () => import('@/screens/admin/recontact')

export const meta = () => adminMeta('Clients à recontacter')

/** Ce que renvoie `GET /api/admin/recontact`. */
export interface RecontactResponse {
  packages: {
    customerId: string
    name: string
    phone: string
    customerPackageId: string
    packageName: string
    remaining: number
    expiresAt: string
  }[]
  away: {
    id: string
    name: string
    phone: string
    lastVisitAt: string
    visitCount: number
    serviceLabel: string
  }[]
}

export const clientLoader = async () => {
  const [data] = await Promise.all([
    adminGet<RecontactResponse>('/api/admin/recontact'),
    screen(),
  ])
  return data
}

const Screen = lazy(screen)

export default function AdminRoute() {
  return <Screen />
}
