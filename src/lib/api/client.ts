import { reportApiFailure } from '@/lib/analytics'

/** `fetch` vers l'API, qui signale les pannes à la mesure du site. */
export const apiFetch = async (
  path: string,
  init?: RequestInit,
): Promise<Response> => {
  const response = await fetch(path, { credentials: 'same-origin', ...init })
  // 503 : la maintenance d'une mise en ligne, pas une panne.
  if (response.status >= 500 && response.status !== 503)
    reportApiFailure(init?.method ?? 'GET', path, response.status)
  return response
}

/**
 * Appels à l'API PHP (`/api`, même origine). Les écritures envoient du JSON :
 * le navigateur y joint l'en-tête `Origin` que l'API exige, et le cookie de
 * session part avec la requête.
 *
 * Une réponse d'erreur garde son corps : l'API y met le même `message` que
 * les actions serveur de la version Next.js, que l'écran affiche tel quel.
 * Seule une panne réseau donne `null`.
 */
export const apiGet = async <T>(path: string): Promise<T | null> => {
  const read = await apiRead<T>(path)
  return read.ok ? read.data : null
}

type ApiRead<T> =
  { ok: true; data: T } | { ok: false; status: number | null; message?: string }

/** Comme `apiGet`, en disant pourquoi rien n'est venu ; `null` : réseau coupé. */
export const apiRead = async <T>(path: string): Promise<ApiRead<T>> => {
  let status: number | null = null
  let message: string | undefined
  try {
    const response = await apiFetch(path, {
      headers: { Accept: 'application/json' },
    })
    status = response.status
    const body = await response.json()
    if (response.ok) return { ok: true, data: body as T }
    if (typeof body?.message === 'string') message = body.message
  } catch {
    // Réseau coupé, ou réponse illisible.
  }
  return { ok: false, status, message }
}

export const apiSend = async <T>(
  path: string,
  body?: unknown,
  method: 'POST' | 'DELETE' = 'POST',
): Promise<T | null> => {
  try {
    const response = await apiFetch(path, {
      method,
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
      },
      body: body === undefined ? undefined : JSON.stringify(body),
    })
    if (response.status === 204) return { ok: true } as T
    return (await response.json()) as T
  } catch {
    return null
  }
}

/** `?a=1&b=2`, sans les valeurs absentes. */
export const query = (
  values: Record<string, string | boolean | undefined>,
): string => {
  const params = new URLSearchParams()
  for (const [key, value] of Object.entries(values))
    if (value !== undefined && value !== false)
      params.set(key, value === true ? '1' : value)
  return `?${params.toString()}`
}
