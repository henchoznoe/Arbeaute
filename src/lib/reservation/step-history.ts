import type { BookingPath } from '@/lib/analytics/events'

/** Ce que porte une entrée de l'historique du navigateur : quel écran, de quel parcours. */
export interface StepEntry {
  parcours: BookingPath
  /** Un rechargement commence un autre fil : ses anciens écrans n'existent plus. */
  trail: string
  rank: number
}

/** Les écrans traversés depuis l'arrivée sur la page, et celui où l'on est. */
export interface StepTrail {
  id: string
  views: readonly string[]
  position: number
  /** L'entrée, d'un fil perdu, sur laquelle celui-ci a commencé. */
  over: StepEntry | null
}

export const startTrail = (
  id: string,
  view: string,
  over: StepEntry | null,
): StepTrail => ({ id, views: [view], position: 0, over })

export const readStepEntry = (state: unknown): StepEntry | null =>
  typeof state === 'object' &&
  state !== null &&
  'trail' in state &&
  'rank' in state &&
  'parcours' in state
    ? (state as StepEntry)
    : null

/**
 * L'écran vient de changer. Un écran déjà traversé se retrouve en reculant, pour
 * que « Retour » à l'écran et sur le téléphone fassent la même chose ; un autre
 * s'ajoute (`delta: 1`) et remplace ce qui suivait.
 */
export const followView = (
  trail: StepTrail,
  view: string,
): { trail: StepTrail; delta: number } => {
  if (trail.views[trail.position] === view) return { trail, delta: 0 }
  const seen = trail.views.lastIndexOf(view, trail.position)
  if (seen >= 0)
    return {
      trail: { ...trail, position: seen },
      delta: seen - trail.position,
    }
  const position = trail.position + 1
  return {
    trail: {
      ...trail,
      views: [...trail.views.slice(0, position), view],
      position,
    },
    delta: 1,
  }
}

/** Ce qu'il faut faire quand le navigateur se pose sur une entrée. */
type Arrival =
  | { type: 'stay' }
  | { type: 'show'; view: string }
  /** Cet écran n'est plus possible : revenir à celui qui est affiché. */
  | { type: 'return'; delta: number }
  /** Des écrans perdus avec l'ancien fil : les passer d'un coup. */
  | { type: 'leave'; delta: number }

export const arriveAt = (
  trail: StepTrail,
  entry: StepEntry,
  canShow: (view: string) => boolean,
): Arrival => {
  if (entry.trail === trail.id) {
    if (entry.rank === trail.position) return { type: 'stay' }
    const view = trail.views[entry.rank]
    return view !== undefined && canShow(view)
      ? { type: 'show', view }
      : { type: 'return', delta: trail.position - entry.rank }
  }
  const { over } = trail
  return over?.trail === entry.trail && entry.rank > over.rank
    ? { type: 'return', delta: over.rank - entry.rank }
    : { type: 'leave', delta: -(entry.rank + 1) }
}
