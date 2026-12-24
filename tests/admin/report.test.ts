import { describe, expect, it } from 'vitest'
import {
  bookedShare,
  describeChange,
  findQuietHours,
  hasEnoughHours,
  shiftPeriod,
  skipEmptyStart,
} from '@/lib/admin/report'

describe('bilan', () => {
  it('passe d’une période à l’autre, changement d’année compris', () => {
    expect(shiftPeriod('2026-12', 1)).toBe('2027-01')
    expect(shiftPeriod('2026-01', -1)).toBe('2025-12')
    expect(shiftPeriod('2026', -1)).toBe('2025')
  })

  it('compare en une phrase, ou se tait', () => {
    expect(describeChange(120, 100, 'août 2026')).toBe(
      '20 % de plus qu’en août 2026',
    )
    expect(describeChange(75, 100, '2025')).toBe('25 % de moins qu’en 2025')
    expect(describeChange(100, 100, '2025')).toBe('Comme en 2025')
    expect(describeChange(100, 0, '2025')).toBeUndefined()
    expect(describeChange(100, undefined, '2025')).toBeUndefined()
  })

  it('ne retient que les heures vraiment calmes', () => {
    const cell = (
      hour: number,
      openMinutes: number,
      bookedMinutes: number,
    ) => ({
      dayOfWeek: 1,
      hour,
      openMinutes,
      bookedMinutes,
    })
    const hours = [
      cell(8, 240, 60),
      cell(9, 240, 200),
      cell(10, 240, 0),
      // Ouverte une seule fois : pas encore une habitude.
      cell(11, 60, 0),
    ]
    expect(findQuietHours(hours).map(({ hour }) => hour)).toEqual([10, 8])
    expect(bookedShare(cell(8, 240, 60))).toBe(25)
    expect(hasEnoughHours([cell(11, 60, 0)])).toBe(false)
  })

  it('commence au premier mois connu et garde les mois vides ensuite', () => {
    const month = (revenueCents: number) => ({ revenueCents, plannedCents: 0 })
    expect(skipEmptyStart([month(0), month(5), month(0)])).toEqual([
      month(5),
      month(0),
    ])
    expect(skipEmptyStart([month(0)])).toEqual([])
  })
})
