import { data, redirect } from 'react-router'
import { apiFetch } from '@/lib/api/client'

/**
 * Lecture d'une route `/api/admin` depuis un `clientLoader`. Une session
 * absente ou expirée renvoie vers la connexion, comme le faisait `proxy.ts` ;
 * un identifiant inconnu donne l'écran « introuvable » de l'administration.
 */
export const adminGet = async <T>(path: string): Promise<T> => {
  const response = await apiFetch(path, {
    headers: { Accept: 'application/json' },
  }).catch(() => {
    // Réseau coupé : l'écran d'erreur s'affiche, sans compter une panne du site.
    throw data(null, { status: 503 })
  })
  if (response.status === 401) throw redirect('/admin/login')
  if (response.status === 404) throw data(null, { status: 404 })
  if (!response.ok) throw data(null, { status: response.status })
  return (await response.json()) as T
}
