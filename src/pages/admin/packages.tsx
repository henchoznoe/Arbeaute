import { lazy } from 'react'
import type { PublicationStatusValue } from '@/components/admin/publication-status'
import { adminMeta } from '@/lib/admin/meta'
import { adminGet } from '@/lib/api/admin'

const screen = () => import('@/screens/admin/packages')

export const meta = () => adminMeta('Forfaits')

/** Ce que renvoie `GET /api/admin/packages`. */
export interface PackagesResponse {
  packages: Array<{
    id: string
    name: string
    sessionCount: number
    priceCents: number
    isVisible: boolean
    isArchived: boolean
    openedCount: number
  }>
  publication: PublicationStatusValue
}

export const clientLoader = async () =>
  (
    await Promise.all([
      adminGet<PackagesResponse>('/api/admin/packages'),
      screen(),
    ])
  )[0]

const Screen = lazy(screen)

export default function AdminRoute() {
  return <Screen />
}
