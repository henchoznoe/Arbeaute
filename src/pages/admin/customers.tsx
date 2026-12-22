import { lazy } from 'react'
import { adminMeta } from '@/lib/admin/meta'
import type { AdminCustomerSearchPage } from '@/lib/admin/search'
import { adminGet } from '@/lib/api/admin'

const screen = () => import('@/screens/admin/customers')

export const meta = () => adminMeta('Clients')

export const clientLoader = async () =>
  (
    await Promise.all([
      adminGet<{ result: AdminCustomerSearchPage }>(
        '/api/admin/search/customers',
      ),
      screen(),
    ])
  )[0].result

const Screen = lazy(screen)

export default function AdminRoute() {
  return <Screen />
}
