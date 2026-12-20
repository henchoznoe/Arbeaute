import { lazy } from 'react'
import { adminMeta } from '@/lib/admin/meta'

const screen = () => import('@/screens/admin/settings')

export const meta = () => adminMeta('Réglages')

/** Rien à lire : la liste des réglages est fixe. */
export const clientLoader = async () => {
  await screen()
  return null
}

const Screen = lazy(screen)

export default function AdminRoute() {
  return <Screen />
}
