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
  try {
    const response = await fetch(path, {
      headers: { Accept: 'application/json' },
      credentials: 'same-origin',
    })
    return response.ok ? ((await response.json()) as T) : null
  } catch {
    return null
  }
}

export const apiSend = async <T>(
  path: string,
  body?: unknown,
  method: 'POST' | 'DELETE' = 'POST',
): Promise<T | null> => {
  try {
    const response = await fetch(path, {
      method,
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
      },
      credentials: 'same-origin',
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
