/**
 * L'état pur du parcours : une visite est une date et ses soins à la suite.
 * À l'écran, on dit « rendez-vous ».
 */

export const MAX_VISIT_SERVICES = 3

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

/** Heure de chaque soin : début + décalage. */
export const serviceStarts = ({ startsAt, offsets }: VisitDraft): Date[] =>
  offsets.map(offset => new Date(Date.parse(startsAt) + offset * 60_000))

export interface ConsentForm {
  url: string
  title: string
}

/** Un formulaire par adresse ; il ne nomme ses soins que s'il y en a plusieurs. */
export const consentForms = (
  services: { label: string; consentFormUrl: string | null }[],
): ConsentForm[] =>
  [...new Set(services.map(service => service.consentFormUrl))]
    .filter(url => url !== null)
    .map(url => {
      const labels = services
        .filter(service => service.consentFormUrl === url)
        .map(service => `«\u00a0${service.label}\u00a0»`)
        .join(' et ')
      return {
        url,
        title: `Un formulaire à apporter${services.length > 1 ? ` pour ${labels}` : ''}`,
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
