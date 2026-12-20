import { lazy } from 'react'
import type { PublicationStatusValue } from '@/components/admin/publication-status'
import type { CatalogCategory } from '@/components/admin/service-catalog-manager'
import { adminMeta } from '@/lib/admin/meta'
import { adminGet } from '@/lib/api/admin'

const screen = () => import('@/screens/admin/services')

export const meta = () => adminMeta('Prestations')

/** Ce que renvoie `GET /api/admin/catalog`. */
export interface CatalogResponse {
  categories: CatalogCategory[]
  publication: PublicationStatusValue
}

export const clientLoader = async () =>
  (
    await Promise.all([
      adminGet<CatalogResponse>('/api/admin/catalog'),
      screen(),
    ])
  )[0]

const Screen = lazy(screen)

export default function AdminRoute() {
  return <Screen />
}
