/**
 * L'état pur du parcours : une visite est une date et ses soins à la suite.
 * À l'écran, on dit « rendez-vous ».
 */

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
