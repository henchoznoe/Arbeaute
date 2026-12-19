import { lazy } from 'react'
import { adminMeta } from '@/lib/admin/meta'

export const meta = () => adminMeta('Page introuvable')

const Screen = lazy(() => import('@/screens/admin/not-found'))

export default function AdminRoute() {
  return <Screen />
}
