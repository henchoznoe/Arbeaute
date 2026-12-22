import { describe, expect, it } from 'vitest'
import { summarizeOpeningHours } from '@/lib/reservation/opening-hours'

const open = [{ start: '08:30', end: '11:30' }]

describe('summarizeOpeningHours', () => {
  it('réunit les jours fermés consécutifs', () => {
    expect(
      summarizeOpeningHours([
        { day: 'Lundi', ranges: open },
        { day: 'Mardi', ranges: open },
        { day: 'Mercredi', ranges: [] },
        { day: 'Jeudi', ranges: [] },
        { day: 'Vendredi', ranges: [] },
      ]),
    ).toEqual([
      { label: 'Lundi', hours: ['08:30 – 11:30'] },
      { label: 'Mardi', hours: ['08:30 – 11:30'] },
      { label: 'Mercredi à vendredi', hours: [] },
    ])
  })

  it('ne réunit pas deux fermetures séparées par un jour ouvert', () => {
    expect(
      summarizeOpeningHours([
        { day: 'Lundi', ranges: [] },
        { day: 'Mardi', ranges: open },
        { day: 'Mercredi', ranges: [] },
      ]).map(line => line.label),
    ).toEqual(['Lundi', 'Mardi', 'Mercredi'])
  })
})
