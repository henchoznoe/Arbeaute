/**
 * Ce que la mesure a le droit de voir, page par page. Une adresse que cette
 * liste ne connaît pas n'est jamais enregistrée : une nouvelle page publique
 * s'ajoute ici.
 */
interface PageRule {
  /** all : tout ; named : nos événements, pages vues et erreurs ; errors : erreurs seules. */
  capture: 'all' | 'named' | 'errors'
  record: boolean
}

const publicPages = new Set([
  '/',
  '/prestations',
  '/forfaits',
  '/institut',
  '/contact',
  '/reservation',
  '/mentions-legales',
  '/conditions-generales',
  '/politique-de-confidentialite',
])

const isAdmin = (path: string): boolean => /^\/admin(\/|$)/.test(path)

export const pageRule = (url: URL, team: boolean): PageRule => {
  const path = url.pathname.replace(/(.)\/$/, '$1')
  if (team || isAdmin(path)) return { capture: 'errors', record: false }
  // Une séance de forfait se réserve connectée : l'écran montre son forfait.
  const ownPackage =
    url.searchParams.get('type') === 'mon-forfait' ||
    url.searchParams.has('utiliserForfait')
  const open =
    !ownPackage &&
    (publicPages.has(path) || /^\/prestations\/[^/]+$/.test(path))
  return { capture: open ? 'all' : 'named', record: open }
}

const keptParams = /^(service|forfait|type|utm_.+)$/

/** Le chemin et les seuls paramètres utiles, sans identifiant de fiche. */
export const cleanUrl = (value: string): string => {
  const relative = value.startsWith('/')
  if (!URL.canParse(value, 'http://site')) return ''
  const url = new URL(value, 'http://site')
  if (isAdmin(url.pathname) || url.pathname.startsWith('/api/'))
    url.pathname = url.pathname
      .split('/')
      .map(segment => (segment.length >= 20 ? ':id' : segment))
      .join('/')
  for (const key of [...url.searchParams.keys()])
    if (!keptParams.test(key)) url.searchParams.delete(key)
  url.hash = ''
  return relative ? url.pathname + url.search : url.href
}

/** Ne touche qu'aux adresses de ce site : un texte ou un autre site reste tel quel. */
export const cleanOwnUrl = (value: string, origin: string): string =>
  /^\/(?!\/)\S*$/.test(value) ||
  value === origin ||
  value.startsWith(`${origin}/`) ||
  value.startsWith(`${origin}?`)
    ? cleanUrl(value)
    : value

const cleanDeep = (value: unknown, origin: string): unknown => {
  if (typeof value === 'string') return cleanOwnUrl(value, origin)
  if (Array.isArray(value)) return value.map(item => cleanDeep(item, origin))
  if (value && Object.getPrototypeOf(value) === Object.prototype)
    return Object.fromEntries(
      Object.entries(value).map(([key, item]) => [
        cleanDeep(key, origin),
        cleanDeep(item, origin),
      ]),
    )
  return value
}

const allowedWhenNamed = new Set([
  '$exception',
  '$pageview',
  '$pageleave',
  '$opt_in',
])

/** `null` : l'événement ne part pas. */
export const cleanEvent = <
  E extends { event: string; properties: Record<string, unknown> },
>(
  event: E,
  fallbackUrl: string,
  team: boolean,
): E | null => {
  // L'enregistreur s'arrête lui-même hors des pages permises (followPage).
  if (event.event === '$snapshot') return team ? null : event

  const { origin } = new URL(fallbackUrl)
  const ruleFor = (address: unknown) =>
    pageRule(
      new URL(
        typeof address === 'string' && URL.canParse(address)
          ? address
          : fallbackUrl,
      ),
      team,
    )
  const { capture } = ruleFor(event.properties.$current_url)
  if (capture === 'errors' && event.event !== '$exception') return null
  if (
    capture === 'named' &&
    event.event.startsWith('$') &&
    !allowedWhenNamed.has(event.event)
  )
    return null

  const properties = { ...event.properties }
  // Les cartes de chaleur partent par lots, qui peuvent couvrir plusieurs pages.
  if (properties.$heatmap_data && typeof properties.$heatmap_data === 'object')
    properties.$heatmap_data = Object.fromEntries(
      Object.entries(properties.$heatmap_data).filter(
        ([address]) => ruleFor(address).capture === 'all',
      ),
    )
  return {
    ...event,
    properties: cleanDeep(properties, origin) as E['properties'],
  }
}
