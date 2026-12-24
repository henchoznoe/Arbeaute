/**
 * L'état pur du parcours : une visite est une date et ses soins à la suite.
 * À l'écran, on dit « rendez-vous ».
 */

export const MAX_VISIT_SERVICES = 3
export const MAX_BOOKING_VISITS = 4

interface ServiceChoice {
  serviceId: string
  hasRealdeals: boolean
}

export interface VisitDraft {
  services: ServiceChoice[]
  /** Vide tant qu'aucune heure n'est choisie. */
  startsAt: string
  /** Minutes entre le début de la visite et celui de chaque soin. */
  offsets: number[]
}

/** Ajouter ou retirer un soin efface toujours l'heure : la durée change. */
export const addService = (visit: VisitDraft, serviceId: string): VisitDraft =>
  visit.services.length >= MAX_VISIT_SERVICES ||
  visit.services.some(service => service.serviceId === serviceId)
    ? visit
    : {
        services: [...visit.services, { serviceId, hasRealdeals: false }],
        startsAt: '',
        offsets: [],
      }

export const removeService = (
  visit: VisitDraft,
  serviceId: string,
): VisitDraft => ({
  services: visit.services.filter(service => service.serviceId !== serviceId),
  startsAt: '',
  offsets: [],
})

/** Mêmes soins, sans heure ni bon : un bon ne vaut que pour sa date. */
export const nextVisit = (visit: VisitDraft): VisitDraft => ({
  services: visit.services.map(service => ({
    ...service,
    hasRealdeals: false,
  })),
  startsAt: '',
  offsets: [],
})

export const sortVisits = (visits: VisitDraft[]): VisitDraft[] =>
  [...visits].sort((a, b) => Date.parse(a.startsAt) - Date.parse(b.startsAt))

/** La date au calendrier, et celles déjà choisies, qui ont toutes une heure. */
export interface BookingDraft {
  editing: VisitDraft
  others: VisitDraft[]
}

/** Remettre une des dates au calendrier ; `null` si elle n'est pas connue. */
export const pickVisit = (
  visits: VisitDraft[],
  visitIndex: number | undefined,
): BookingDraft | null => {
  const editing = visits[visitIndex ?? -1]
  return editing
    ? { editing, others: visits.filter(visit => visit !== editing) }
    : null
}

/** Heure prise entre-temps : seule la date en cause perd la sienne. */
export const resolveConflict = (
  visits: VisitDraft[],
  visitIndex: number | undefined,
): BookingDraft | null => {
  const picked = pickVisit(visits, visitIndex)
  return (
    picked && {
      ...picked,
      editing: { ...picked.editing, startsAt: '', offsets: [] },
    }
  )
}

/** Heure de chaque soin : début + décalage. */
export const serviceStarts = ({ startsAt, offsets }: VisitDraft): Date[] =>
  offsets.map(offset => new Date(Date.parse(startsAt) + offset * 60_000))

export interface ConsentForm {
  url: string
  title: string
}

/** Le même soin peut revenir à plusieurs dates. */
const labelsOf = (services: { label: string }[]): string[] => [
  ...new Set(services.map(service => service.label)),
]

/** Un formulaire par adresse ; il ne nomme ses soins que s'il y en a plusieurs. */
export const consentForms = (
  services: { label: string; consentFormUrl: string | null }[],
): ConsentForm[] =>
  [...new Set(services.map(service => service.consentFormUrl))]
    .filter(url => url !== null)
    .map(url => {
      const labels = labelsOf(
        services.filter(service => service.consentFormUrl === url),
      )
        .map(label => `«\u00a0${label}\u00a0»`)
        .join(' et ')
      return {
        url,
        title: `Un formulaire à apporter${labelsOf(services).length > 1 ? ` pour ${labels}` : ''}`,
      }
    })

/** Paramètres `services`, `vouchers`, `busy` ; sert aussi de clé de cache. */
export const availabilityParams = (
  visit: VisitDraft,
  others: VisitDraft[],
): Record<string, string> => {
  const vouchers = visit.services
    .filter(service => service.hasRealdeals)
    .map(service => service.serviceId)
    .join(',')
  const busy = others
    .map(
      other =>
        `${other.startsAt}~${other.services.map(service => service.serviceId).join('.')}`,
    )
    .join(',')
  return {
    services: visit.services.map(service => service.serviceId).join(','),
    ...(vouchers && { vouchers }),
    ...(busy && { busy }),
  }
}

/** Une carte par visite, dans l'ordre reçu. Sans `visitId`, chacun reste seul. */
export const groupByVisit = <T extends { id: string; visitId?: string | null }>(
  items: T[],
): T[][] => {
  // Sans `Map.groupBy` : trop récent pour les navigateurs visés.
  const groups = new Map<string, T[]>()
  for (const item of items) {
    const key = item.visitId ?? item.id
    groups.set(key, [...(groups.get(key) ?? []), item])
  }
  return [...groups.values()]
}

/** Minutes d'attente laissées en retirant un soin ; `services` par heure. */
export const gapAfterCancelling = (
  services: { id: string; startsAt: string; endsAt: string }[],
  id: string,
): number => {
  const index = services.findIndex(service => service.id === id)
  const before = services[index - 1]
  const after = services[index + 1]
  return before && after
    ? (Date.parse(after.startsAt) - Date.parse(before.endsAt)) / 60_000
    : 0
}
