import { lazy } from 'react'
import { adminMeta } from '@/lib/admin/meta'

const screen = () => import('@/screens/admin/aide')

export const meta = () => adminMeta('Aide')

/** Rien à lire dans l'API : la session est vérifiée par la mise en page. */
export const clientLoader = async () => {
  await screen()
  return null
}

const Screen = lazy(screen)

export default function AdminRoute() {
  return <Screen />
}
