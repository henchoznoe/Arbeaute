import { lazy } from 'react'
import { adminMeta } from '@/lib/admin/meta'
import { adminGet } from '@/lib/api/admin'

const screen = () => import('@/screens/admin/package-credits')

export const meta = () => adminMeta('Séances de forfait à décider')

/** Ce que renvoie `GET /api/admin/package-credits`. */
export interface PackageCreditsResponse {
  sessions: {
    id: string
    customerPackageId: string
    packageNameSnapshot: string
    customerFirstName: string | null
    customerLastName: string
    serviceNameSnapshot: string
    startsAt: string
  }[]
}

export const clientLoader = async () =>
  (
    await Promise.all([
      adminGet<PackageCreditsResponse>('/api/admin/package-credits'),
      screen(),
    ])
  )[0]

const Screen = lazy(screen)

export default function AdminRoute() {
  return <Screen />
}
