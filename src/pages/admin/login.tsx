import { lazy } from 'react'
import { redirect } from 'react-router'
import { adminMeta } from '@/lib/admin/meta'
import { apiFetch } from '@/lib/api/client'

const screen = () => import('@/screens/admin/login')

export const meta = () => adminMeta('Connexion')

/** Déjà connectée, Arzu va directement à l'agenda. */
export const clientLoader = async () => {
  const [response] = await Promise.all([
    apiFetch('/api/admin/session', {
      headers: { Accept: 'application/json' },
    }).catch(() => null),
    screen(),
  ])
  if (response?.ok) throw redirect('/admin')
  return null
}

const Screen = lazy(screen)

export default function AdminRoute() {
  return <Screen />
}
