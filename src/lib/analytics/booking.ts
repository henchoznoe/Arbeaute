import type { AnalyticsEvents, BookingPath } from './events'

interface Outcome {
  ok: boolean
  reason?: string
  booking?: { visits: { services: unknown[] }[] }
}

/** Ce que la réponse de l'API dit d'un envoi ; `null` quand elle n'est pas venue. */
export const bookingOutcome = (
  parcours: BookingPath,
  result: Outcome | null,
):
  | ['reservation_reussie', AnalyticsEvents['reservation_reussie']]
  | ['reservation_refusee', AnalyticsEvents['reservation_refusee']] => {
  if (!result?.ok)
    return [
      'reservation_refusee',
      { parcours, raison: result ? (result.reason ?? 'INCONNUE') : 'PANNE' },
    ]
  // Un forfait se réserve une séance à la fois.
  const visits = result.booking?.visits ?? [{ services: [null] }]
  return [
    'reservation_reussie',
    {
      parcours,
      soins: visits.flatMap(visit => visit.services).length,
      dates: visits.length,
    },
  ]
}

type Step = AnalyticsEvents['reservation_etape']

/** Signale une étape quand on y arrive, pas à chaque rendu ; `null` : hors parcours. */
export const createStepReporter = (report: (step: Step) => void) => {
  let current: Step['etape'] | null = null
  return (step: Step | null): void => {
    const arrived = step !== null && step.etape !== current
    current = step?.etape ?? null
    if (arrived) report(step)
  }
}
