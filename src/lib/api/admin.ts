import { data, redirect } from 'react-router'

/**
 * Lecture d'une route `/api/admin` depuis un `clientLoader`. Une session
 * absente ou expirée renvoie vers la connexion, comme le faisait `proxy.ts` ;
 * un identifiant inconnu donne l'écran « introuvable » de l'administration.
 */
export const adminGet = async <T>(path: string): Promise<T> => {
  const response = await fetch(path, {
    headers: { Accept: 'application/json' },
    credentials: 'same-origin',
  })
  if (response.status === 401) throw redirect('/admin/login')
  if (response.status === 404) throw data(null, { status: 404 })
  if (!response.ok) throw new Error(`L’API a répondu ${response.status}.`)
  return (await response.json()) as T
}
