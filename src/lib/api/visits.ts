/**
 * La mesure des visites : la page vue et, à l'arrivée, le site d'où l'on vient.
 * Rien n'est écrit sur l'appareil ; l'origine reste en mémoire le temps de la
 * visite, pour savoir laquelle mène à une réservation.
 */
interface Arrival {
  host?: string
  campaign?: string
}

let arrival: Arrival | undefined
let started = false

/** `undefined` quand la page vient du site lui-même : rechargée, ou ouverte à côté. */
export const readArrival = (
  referrer: string,
  location: Pick<URL, 'host' | 'searchParams'>,
): Arrival | undefined => {
  const host = URL.canParse(referrer) ? new URL(referrer).hostname : undefined
  if (host && host === location.host.replace(/:\d+$/, '')) return undefined
  // `rwg_token` : le bouton « Réserver en ligne » de la fiche Google.
  const campaign = location.searchParams.has('rwg_token')
    ? 'fiche-google'
    : (location.searchParams.get('utm_source') ?? undefined)
  return { host, campaign }
}

const send = (body: unknown): void => {
  // Part même si la page se ferme ; un échec ne regarde personne.
  void fetch('/api/visits', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    credentials: 'same-origin',
    keepalive: true,
    body: JSON.stringify(body),
  }).catch(() => undefined)
}

export const refusesMeasure = (): boolean =>
  (navigator as Navigator & { globalPrivacyControl?: boolean })
    .globalPrivacyControl === true || navigator.doNotTrack === '1'

export const countPage = (path: string): void => {
  if (path.startsWith('/admin') || refusesMeasure()) return
  const first = !started
  started = true
  if (first)
    arrival = readArrival(document.referrer, new URL(window.location.href))
  send({ path, arrival: first ? arrival : undefined })
}

export const countBooking = (): void => {
  if (!refusesMeasure()) send({ booking: true, arrival })
}
