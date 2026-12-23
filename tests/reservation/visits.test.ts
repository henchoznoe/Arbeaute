import { describe, expect, it } from 'vitest'
import { formatVisitPrice } from '@/lib/reservation/realdeals'
import {
  addService,
  availabilityParams,
  consentForms,
  removeService,
  serviceStarts,
  type VisitDraft,
} from '@/lib/reservation/visits'

const visit = (
  services: VisitDraft['services'],
  startsAt = '',
): VisitDraft => ({ services, startsAt, offsets: [] })

const visage = { serviceId: 'svc-visage', hasRealdeals: false }
const sourcils = { serviceId: 'svc-sourcils', hasRealdeals: false }

describe('addService et removeService', () => {
  const chosen: VisitDraft = {
    services: [{ ...visage, hasRealdeals: true }],
    startsAt: '2026-08-10T06:00:00.000Z',
    offsets: [0],
  }

  it('ajoute à la suite, sans bon, et efface l’heure', () => {
    expect(addService(chosen, 'svc-sourcils')).toEqual(
      visit([{ ...visage, hasRealdeals: true }, sourcils]),
    )
  })

  it('ne change rien pour un soin déjà pris ou un quatrième soin', () => {
    expect(addService(chosen, 'svc-visage')).toEqual(chosen)
    const full = {
      ...chosen,
      services: [
        visage,
        sourcils,
        { serviceId: 'svc-dos', hasRealdeals: false },
      ],
    }
    expect(addService(full, 'svc-bras')).toEqual(full)
  })

  it('retire un soin, même le premier, et efface l’heure', () => {
    expect(
      removeService(
        { ...chosen, services: [visage, sourcils], offsets: [0, 90] },
        'svc-visage',
      ),
    ).toEqual(visit([sourcils]))
  })
})

describe('serviceStarts', () => {
  it('décale chaque soin depuis le début', () => {
    expect(
      serviceStarts({
        services: [visage, sourcils],
        startsAt: '2026-08-10T06:00:00.000Z',
        offsets: [0, 40],
      }).map(start => start.toISOString()),
    ).toEqual(['2026-08-10T06:00:00.000Z', '2026-08-10T06:40:00.000Z'])
  })
})

describe('consentForms', () => {
  const dos = { label: 'Laser — Dos', consentFormUrl: '/laser.pdf' }

  it('ne nomme pas le soin quand il est seul', () => {
    expect(consentForms([dos])).toEqual([
      { url: '/laser.pdf', title: 'Un formulaire à apporter' },
    ])
  })

  it('annonce chaque formulaire différent, avec son soin', () => {
    expect(
      consentForms([dos, { label: 'Microblading', consentFormUrl: '/mb.pdf' }]),
    ).toEqual([
      {
        url: '/laser.pdf',
        title: 'Un formulaire à apporter pour «\u00a0Laser — Dos\u00a0»',
      },
      {
        url: '/mb.pdf',
        title: 'Un formulaire à apporter pour «\u00a0Microblading\u00a0»',
      },
    ])
  })

  it('n’annonce qu’une fois un formulaire commun, et dit pour quels soins', () => {
    expect(
      consentForms([
        dos,
        { label: 'Manucure', consentFormUrl: null },
        { label: 'Laser — Bras', consentFormUrl: '/laser.pdf' },
      ]),
    ).toEqual([
      {
        url: '/laser.pdf',
        title:
          'Un formulaire à apporter pour «\u00a0Laser — Dos\u00a0» et «\u00a0Laser — Bras\u00a0»',
      },
    ])
  })
})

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

describe('formatVisitPrice', () => {
  const paid = { priceCents: 9000, hasRealdeals: false }
  const voucher = { priceCents: 3000, hasRealdeals: true }

  it('additionne ce qui se paie et rappelle les bons', () => {
    expect(formatVisitPrice([paid, { ...paid, priceCents: 3000 }])).toBe(
      '120\u00a0CHF',
    )
    expect(formatVisitPrice([paid, voucher])).toBe(
      '90\u00a0CHF et bon Realdeals',
    )
    expect(formatVisitPrice([voucher, voucher])).toBe('bons Realdeals')
  })
})
