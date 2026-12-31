import { afterEach, describe, expect, it, vi } from 'vitest'
import {
  readSavedBooking,
  restorePackageBooking,
  restoreVisits,
  saveBooking,
} from '@/lib/reservation/saved-booking'

const services = [
  { id: 'a', slug: 'soin-a' },
  { id: 'b', slug: 'soin-b' },
]
const now = Date.parse('2026-08-10T00:00:00.000Z')
const soon = '2026-08-12T08:00:00.000Z'
const later = '2026-08-19T08:00:00.000Z'
const past = '2026-08-09T08:00:00.000Z'
const visit = (startsAt: string, ...ids: string[]) => ({
  services: ids.map(serviceId => ({ serviceId, hasRealdeals: false })),
  startsAt,
  offsets: startsAt ? ids.map((_, index) => index * 30) : [],
})
const restore = (saved: unknown, slug: string | null = null) =>
  restoreVisits(saved, services, slug, now)

describe('reprendre une réservation', () => {
  it('rend le soin, l’heure et les autres dates', () => {
    const saved = {
      visit: visit('', 'a'),
      others: [visit(soon, 'b')],
      addingDate: true,
    }
    expect(restore(saved)).toEqual({
      editing: saved.visit,
      others: saved.others,
      addingDate: true,
    })
  })

  it('oublie une heure passée et une date devenue impossible', () => {
    expect(
      restore({
        visit: visit(past, 'a', 'b'),
        others: [visit(past, 'a'), visit(soon, 'retiré')],
        addingDate: true,
      }),
    ).toEqual({ editing: visit('', 'a', 'b'), others: [], addingDate: false })
  })

  it('garde les autres dates quand le soin en cours a disparu', () => {
    expect(
      restore({
        visit: visit('', 'retiré'),
        others: [visit(soon, 'a'), visit(later, 'b')],
        addingDate: true,
      }),
    ).toEqual({
      editing: visit(later, 'b'),
      others: [visit(soon, 'a')],
      addingDate: false,
    })
  })

  it('suit un lien vers un autre soin', () => {
    const saved = { visit: visit(soon, 'a'), others: [], addingDate: false }
    expect(restore(saved, 'soin-a')?.editing).toEqual(saved.visit)
    expect(restore(saved, 'soin-b')).toBeNull()
  })

  it.each([
    ['rien', null],
    ['autre chose', { visit: 'a' }],
    [
      'un soin sans heure',
      { visit: visit('', 'a'), others: [], addingDate: false },
    ],
  ])('ne reprend pas %s', (_, saved) => expect(restore(saved)).toBeNull())

  it('reprend une séance de forfait encore à venir', () => {
    const packages = [{ id: 'p', services: [{ id: 'a' }] }]
    const saved = { packageId: 'p', serviceId: 'a', startsAt: soon }
    const again = (value: unknown, requested: string | null = null) =>
      restorePackageBooking(value, packages, requested, now)
    expect(again(saved)).toEqual(saved)
    expect(again(saved, 'p')).toEqual(saved)
    expect(again(saved, 'autre')).toBeNull()
    expect(again({ ...saved, startsAt: past })).toBeNull()
    expect(again({ ...saved, serviceId: 'b' })).toBeNull()
  })
})

describe('le stockage de l’onglet', () => {
  afterEach(() => vi.unstubAllGlobals())

  it('ne casse rien quand il est refusé ou illisible', () => {
    const refuse = () => {
      throw new Error('SecurityError')
    }
    vi.stubGlobal('sessionStorage', { getItem: refuse, setItem: refuse })
    expect(() => saveBooking('soin', {})).not.toThrow()
    expect(readSavedBooking('soin')).toBeNull()
    vi.stubGlobal('sessionStorage', { getItem: () => '{' })
    expect(readSavedBooking('soin')).toBeNull()
  })
})
