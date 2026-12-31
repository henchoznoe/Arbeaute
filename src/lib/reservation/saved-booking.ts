import { z } from 'zod/v4'
import type { BookingPath } from '@/lib/analytics/events'
import type { BookingDraft, VisitDraft } from '@/lib/reservation/visits'

/**
 * Le choix en cours, gardé le temps de l'onglet : soin, date et heure, jamais
 * les coordonnées. À la reprise, le calendrier revérifie l'heure.
 */
const keyOf = (parcours: BookingPath): string =>
  `arbeaute:reservation:${parcours}`

/** `null` efface. Stockage plein ou refusé : on réserve quand même. */
export const saveBooking = (parcours: BookingPath, choice: unknown): void => {
  try {
    if (choice === null) sessionStorage.removeItem(keyOf(parcours))
    else sessionStorage.setItem(keyOf(parcours), JSON.stringify(choice))
  } catch {
    // Rien à reprendre, rien de plus.
  }
}

export const readSavedBooking = (parcours: BookingPath): unknown => {
  try {
    return JSON.parse(sessionStorage.getItem(keyOf(parcours)) ?? 'null')
  } catch {
    return null
  }
}

const visitSchema = z.object({
  services: z.array(
    z.object({ serviceId: z.string(), hasRealdeals: z.boolean() }),
  ),
  startsAt: z.string(),
  offsets: z.array(z.number()),
})

const visitsSchema = z.object({
  visit: visitSchema,
  others: z.array(visitSchema),
  addingDate: z.boolean(),
})

const stillAhead = (startsAt: string, now: number): boolean =>
  Date.parse(startsAt) > now

/**
 * Ce qui vaut encore : le catalogue a pu changer, et l'heure passer. Un lien
 * vers un autre soin commence une autre réservation.
 */
export const restoreVisits = (
  saved: unknown,
  services: { id: string; slug: string }[],
  requestedSlug: string | null,
  now: number,
): (BookingDraft & { addingDate: boolean }) | null => {
  const parsed = visitsSchema.safeParse(saved)
  if (!parsed.success) return null
  const isKnown = ({ serviceId }: { serviceId: string }) =>
    services.some(({ id }) => id === serviceId)
  const others = parsed.data.others.filter(
    other => stillAhead(other.startsAt, now) && other.services.every(isKnown),
  )
  const current = parsed.data.visit
  const kept = current.services.filter(isKnown)
  const intact =
    kept.length === current.services.length && stillAhead(current.startsAt, now)
  const visit: VisitDraft = intact
    ? current
    : { services: kept, startsAt: '', offsets: [] }

  const last = others.at(-1)
  const draft =
    kept.length > 0
      ? { editing: visit, others }
      : last && { editing: last, others: others.slice(0, -1) }
  if (!draft) return null

  const all = [draft.editing, ...draft.others]
  const requested = services.find(({ slug }) => slug === requestedSlug)
  if (
    requested &&
    !all.some(({ services: chosen }) =>
      chosen.some(({ serviceId }) => serviceId === requested.id),
    )
  )
    return null
  // Un soin seul, sans heure : autant montrer la liste, ou suivre le lien.
  if (!all.some(({ startsAt }) => startsAt) && kept.length < 2) return null
  return {
    ...draft,
    addingDate:
      parsed.data.addingDate && kept.length > 0 && draft.others.length > 0,
  }
}

const packageSchema = z.object({
  packageId: z.string(),
  serviceId: z.string(),
  startsAt: z.string(),
})

export type SavedPackageBooking = z.infer<typeof packageSchema>

/** Même règle pour une séance de forfait ; `requestedId` : le forfait du lien suivi. */
export const restorePackageBooking = (
  saved: unknown,
  packages: { id: string; services: { id: string }[] }[],
  requestedId: string | null,
  now: number,
): SavedPackageBooking | null => {
  const parsed = packageSchema.safeParse(saved)
  if (!parsed.success) return null
  const { packageId, serviceId, startsAt } = parsed.data
  const known = packages
    .find(({ id }) => id === packageId)
    ?.services.some(({ id }) => id === serviceId)
  return known &&
    stillAhead(startsAt, now) &&
    (requestedId === null || requestedId === packageId)
    ? parsed.data
    : null
}
