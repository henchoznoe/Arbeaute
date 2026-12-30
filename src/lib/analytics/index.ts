import { refusesMeasure } from '@/lib/api/visits'
import type { AnalyticsEvents } from './events'
import { createQueue } from './queue'

/**
 * La seule partie de la mesure chargée avec la page. PostHog arrive ensuite,
 * quand le navigateur est au repos ; ce qui se passe avant attend ici.
 */
const queue = createQueue<typeof import('./client')>(50)

/** Émis par le pied de page pour rouvrir la demande d'accord. */
export const RECORDING_CHOICE_EVENT = 'mesure:choix'

const teamKey = 'arbeaute:equipe'

/** Un événement hors de la liste, ou sans ses détails, ne compile pas. */
type Tracked = {
  [K in keyof AnalyticsEvents]: AnalyticsEvents[K] extends undefined
    ? [name: K]
    : [name: K, details: AnalyticsEvents[K]]
}[keyof AnalyticsEvents]

export const track = (...[name, details]: Tracked): void => {
  const at = new Date()
  const url = window.location.href
  queue.push(client => client.capture(name, details, at, url))
}

export const reportError = (error: unknown): void => {
  const url = window.location.href
  queue.push(client => client.captureError(error, url))
}

export const reportApiFailure = (
  method: string,
  path: string,
  status: number,
): void => {
  const url = window.location.href
  queue.push(client => client.captureApiFailure(method, path, status, url))
}

/** À appeler dès que la page change, avant que l'enregistreur ne la voie. */
export const followPage = (): void => {
  queue.push(client => client.followPage())
}

/** Un appareil qui a ouvert l'administration n'est plus compté comme client. */
export const markTeamDevice = (): void => {
  try {
    localStorage.setItem(teamKey, '1')
  } catch {
    // Stockage refusé : l'appareil restera compté.
  }
}

export const isTeamDevice = (): boolean => {
  try {
    return localStorage.getItem(teamKey) !== null
  } catch {
    return false
  }
}

// Safari ne connaît pas `requestIdleCallback`.
const whenIdle = (): Promise<unknown> =>
  new Promise(resolve => {
    if ('requestIdleCallback' in window) requestIdleCallback(resolve)
    else setTimeout(resolve, 1500)
  })

const start = async (): Promise<boolean> => {
  if (!import.meta.env.VITE_POSTHOG_TOKEN || refusesMeasure()) {
    queue.close()
    return false
  }
  const onError = (event: ErrorEvent) =>
    reportError(event.error ?? event.message)
  const onRejection = (event: PromiseRejectionEvent) =>
    reportError(event.reason)
  window.addEventListener('error', onError)
  window.addEventListener('unhandledrejection', onRejection)
  try {
    await whenIdle()
    const client = await import('./client')
    client.start(import.meta.env.VITE_POSTHOG_TOKEN)
    queue.open(client)
    return true
  } catch {
    // Bloqué ou injoignable : le site continue sans mesure.
    queue.close()
    return false
  } finally {
    window.removeEventListener('error', onError)
    window.removeEventListener('unhandledrejection', onRejection)
  }
}

let starting: Promise<boolean> | undefined

/** Faux : pas de mesure, donc rien à demander à la personne. */
export const startAnalytics = (): Promise<boolean> => {
  starting ??= start()
  return starting
}
