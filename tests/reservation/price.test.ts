import { describe, expect, it } from 'vitest'
import {
  formatAppointmentPrice,
  formatVisitPrice,
} from '@/lib/reservation/realdeals'
import { parsePriceCents } from '@/lib/utils/format'

describe('prix saisi à la main', () => {
  it.each([
    ['80', 8000],
    ['75.50', 7550],
    ['75,5', 7550],
    ['1’250 CHF', 125000],
    ['19.99', 1999],
    ['0', 0],
  ])('lit « %s »', (text, cents) => {
    expect(parsePriceCents(text)).toBe(cents)
  })

  it.each(['', '-5', 'gratuit', '12.345', '1000000'])('refuse « %s »', text => {
    expect(parsePriceCents(text)).toBeNull()
  })

  it('dit « Offert » plutôt que 0 CHF', () => {
    expect(formatAppointmentPrice({ servicePriceCents: 0 })).toBe('Offert')
    expect(formatVisitPrice([{ priceCents: 0, hasRealdeals: false }])).toBe(
      'Offert',
    )
  })
})
