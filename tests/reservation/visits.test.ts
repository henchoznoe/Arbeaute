import { describe, expect, it } from 'vitest'
import { formatVisitPrice } from '@/lib/reservation/realdeals'
import {
  addService,
  availabilityParams,
  consentForms,
  gapAfterCancelling,
  groupByVisit,
  nextVisit,
  pickVisit,
  removeService,
  resolveConflict,
  serviceStarts,
  sortVisits,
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

describe('plusieurs dates', () => {
  const lundi: VisitDraft = {
    services: [visage, { ...sourcils, hasRealdeals: true }],
    startsAt: '2026-08-10T06:00:00.000Z',
    offsets: [0, 90],
  }
  const mardi: VisitDraft = {
    services: [sourcils],
    startsAt: '2026-08-11T12:00:00.000Z',
    offsets: [0],
  }

  it('reprend les mêmes soins, sans heure ni bon', () => {
    expect(nextVisit(lundi)).toEqual(visit([visage, sourcils]))
  })

  it('trie les dates par heure sans toucher à la liste reçue', () => {
    const chosen = [mardi, lundi]
    expect(sortVisits(chosen)).toEqual([lundi, mardi])
    expect(chosen).toEqual([mardi, lundi])
  })

  it('reprend une date avec son heure et garde les autres', () => {
    expect(pickVisit([lundi, mardi], 0)).toEqual({
      editing: lundi,
      others: [mardi],
    })
    expect(pickVisit([], -1)).toBeNull()
  })

  it('n’efface que l’heure de la date en cause', () => {
    expect(resolveConflict([lundi, mardi], 1)).toEqual({
      editing: visit([sourcils]),
      others: [lundi],
    })
  })

  it('ne devine pas la date en cause', () => {
    expect(resolveConflict([lundi, mardi], undefined)).toBeNull()
    expect(resolveConflict([lundi, mardi], 2)).toBeNull()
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

  it('ne répète pas un soin pris à plusieurs dates', () => {
    expect(consentForms([dos, dos])).toEqual(consentForms([dos]))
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

describe('groupByVisit', () => {
  it('réunit les soins d’une même visite et garde l’ordre', () => {
    const items = [
      { id: 'a', visitId: 'v' },
      { id: 'b', visitId: null },
      { id: 'c', visitId: 'v' },
    ]
    expect(
      groupByVisit(items).map(group => group.map(item => item.id)),
    ).toEqual([['a', 'c'], ['b']])
  })

  it('laisse chaque rendez-vous seul sans `visitId`', () => {
    expect(
      groupByVisit([{ id: 'a' }, { id: 'b', visitId: null }, { id: 'c' }]),
    ).toHaveLength(3)
  })
})

describe('gapAfterCancelling', () => {
  const at = (id: string, from: string, to: string) => ({
    id,
    startsAt: `2026-08-10T${from}:00.000Z`,
    endsAt: `2026-08-10T${to}:00.000Z`,
  })
  const services = [
    at('a', '06:00', '07:00'),
    at('b', '07:00', '08:00'),
    at('c', '08:00', '08:30'),
  ]

  it('rend l’attente laissée par le soin du milieu', () => {
    expect(gapAfterCancelling(services, 'b')).toBe(60)
  })

  it('ne laisse rien en retirant le premier ou le dernier', () => {
    expect(gapAfterCancelling(services, 'a')).toBe(0)
    expect(gapAfterCancelling(services, 'c')).toBe(0)
  })
})
