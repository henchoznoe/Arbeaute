import { describe, expect, it } from 'vitest'
import { availabilityParams, type VisitDraft } from '@/lib/reservation/visits'

const visit = (
  services: VisitDraft['services'],
  startsAt = '',
): VisitDraft => ({ services, startsAt, offsets: [] })

const visage = { serviceId: 'svc-visage', hasRealdeals: false }
const sourcils = { serviceId: 'svc-sourcils', hasRealdeals: false }

describe('availabilityParams', () => {
  it('ne nomme que le soin quand il n’y a ni bon ni autre date', () => {
    expect(availabilityParams(visit([sourcils]), [])).toEqual({
      services: 'svc-sourcils',
    })
  })

  it('garde l’ordre des soins et nomme ceux pris avec un bon', () => {
    expect(
      availabilityParams(
        visit([visage, { ...sourcils, hasRealdeals: true }]),
        [],
      ),
    ).toEqual({ services: 'svc-visage,svc-sourcils', vouchers: 'svc-sourcils' })
  })

  it('compte les dates déjà choisies comme prises', () => {
    const taken = visit(
      [{ serviceId: 'svc.sourcils', hasRealdeals: false }],
      '2026-08-10T07:00:00.000Z',
    )
    expect(availabilityParams(visit([sourcils]), [taken]).busy).toBe(
      '2026-08-10T07:00:00.000Z~svc.sourcils',
    )
    expect(
      availabilityParams(visit([sourcils]), [
        taken,
        visit(
          [sourcils, { serviceId: 'svc-visage', hasRealdeals: true }],
          '2026-08-11T12:00:00.000Z',
        ),
      ]).busy,
    ).toBe(
      '2026-08-10T07:00:00.000Z~svc.sourcils,2026-08-11T12:00:00.000Z~svc-sourcils.svc-visage',
    )
  })
})
