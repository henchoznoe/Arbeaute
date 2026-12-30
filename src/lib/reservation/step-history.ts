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
  /** `delta` : ce qu'il reste à reculer pour être sur l'entrée de cet écran. */
  | { type: 'show'; view: string; rank: number; delta: number }
  /** Rien à montrer là : revenir à l'écran affiché. */
  | { type: 'return'; delta: number }
  /** Plus rien à montrer derrière : quitter la page d'un coup. */
  | { type: 'leave'; delta: number }

/**
 * Vers l'avant, un écran devenu impossible ramène où l'on était. Vers
 * l'arrière, il se passe : y rester bloquerait le bouton « retour ».
 */
export const arriveAt = (
  trail: StepTrail,
  entry: StepEntry,
  canShow: (view: string) => boolean,
  /** Un envoi est en route, ou tout est réservé : aucune étape ne s'ouvre. */
  locked = false,
): Arrival => {
  const { id, over, position, views } = trail
  if (entry.trail !== id)
    return over?.trail === entry.trail && entry.rank > over.rank
      ? { type: 'return', delta: over.rank - entry.rank }
      : { type: 'leave', delta: -(entry.rank + 1) }

  if (entry.rank === position) return { type: 'stay' }
  const back = { type: 'return', delta: position - entry.rank } as const
  if (locked) return back
  const backwards = entry.rank < position
  for (let rank = entry.rank; rank >= 0; rank--) {
    const view = views[rank]
    if (view !== undefined && view !== views[position] && canShow(view))
      return { type: 'show', view, rank, delta: rank - entry.rank }
    if (!backwards) return back
  }
  return { type: 'leave', delta: -(entry.rank + 1) }
}
