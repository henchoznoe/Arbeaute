import { lazy } from 'react'
import { adminMeta } from '@/lib/admin/meta'

const screen = () => import('@/screens/admin/data')

export const meta = () => adminMeta('Données et confidentialité')

/** Les téléchargements sont des liens vers l'API ; rien à lire au chargement. */
export const clientLoader = async () => {
  await screen()
  return null
}

const Screen = lazy(screen)

export default function AdminRoute() {
  return <Screen />
}
