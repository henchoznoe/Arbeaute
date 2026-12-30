import { describe, expect, it } from 'vitest'
import { bookingOutcome, createStepReporter } from '@/lib/analytics/booking'
import type { AnalyticsEvents } from '@/lib/analytics/events'

type Step = AnalyticsEvents['reservation_etape']

describe('bookingOutcome', () => {
  it('compte les soins et les dates réservés', () => {
    const booking = { visits: [{ services: [1, 2] }, { services: [3] }] }
    expect(bookingOutcome('soin', { ok: true, booking })).toEqual([
      'reservation_reussie',
      { parcours: 'soin', soins: 3, dates: 2 },
    ])
  })

  it('compte une séance pour un forfait', () => {
    expect(bookingOutcome('forfait', { ok: true })).toEqual([
      'reservation_reussie',
      { parcours: 'forfait', soins: 1, dates: 1 },
    ])
  })

  it.each([
    [{ ok: false, reason: 'SLOT_CONFLICT' }, 'SLOT_CONFLICT'],
    [{ ok: false }, 'INCONNUE'],
    [null, 'PANNE'],
  ])('dit pourquoi une réservation est refusée : %o', (result, raison) => {
    expect(bookingOutcome('soin', result)).toEqual([
      'reservation_refusee',
      { parcours: 'soin', raison },
    ])
  })
})

describe('createStepReporter', () => {
  const reported = (steps: (Step | null)[]): Step['etape'][] => {
    const seen: Step['etape'][] = []
    const report = createStepReporter(step => seen.push(step.etape))
    for (const step of steps) report(step)
    return seen
  }
  const at = (etape: Step['etape'], soin?: string): Step => ({
    parcours: 'soin',
    etape,
    soin,
  })

  it('signale chaque arrivée, retour en arrière compris', () => {
    expect(
      reported([
        at('soin'),
        at('date'),
        at('date'),
        at('soin'),
        null,
        at('soin'),
      ]),
    ).toEqual(['soin', 'date', 'soin', 'soin'])
  })

  it('ne prend pas un autre soin pour une nouvelle arrivée', () => {
    expect(reported([at('date', 'laser'), at('date', 'ongles')])).toEqual([
      'date',
    ])
  })
})
