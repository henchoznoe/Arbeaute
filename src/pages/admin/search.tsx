import { lazy } from 'react'
import { adminMeta } from '@/lib/admin/meta'
import type {
  AdminCustomerSearchPage,
  AdminSearchPage,
  AdminSearchService,
} from '@/lib/admin/search'
import { adminGet } from '@/lib/api/admin'

const screen = () => import('@/screens/admin/search')

export const meta = () => adminMeta('Rechercher')

/** Ce que renvoie `GET /api/admin/search` : les soins et la première page de chaque onglet. */
export interface SearchResponse {
  services: AdminSearchService[]
  appointments: AdminSearchPage
  customers: AdminCustomerSearchPage
}

export const clientLoader = async () =>
  (
    await Promise.all([adminGet<SearchResponse>('/api/admin/search'), screen()])
  )[0]

const Screen = lazy(screen)

export default function AdminRoute() {
  return <Screen />
}
