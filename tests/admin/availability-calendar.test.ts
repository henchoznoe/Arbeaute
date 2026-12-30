import { readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'
import {
  countVisitsByDay,
  describeExceptionDay,
  getExceptionCountNoun,
  getMonthCalendarDateKeys,
  groupAvailabilityExceptions,
  hasAvailabilityExceptionOverlap,
  isAlreadyClosed,
  toAvailabilityCalendarSegment,
} from '@/lib/admin/availability-calendar'

describe('admin availability calendar', () => {
  it('builds a stable six-week grid starting on Monday', () => {
    const dates = getMonthCalendarDateKeys('2026-08')
    expect(dates).toHaveLength(42)
    expect(dates[0]).toBe('2026-07-27')
    expect(dates.at(-1)).toBe('2026-09-06')
  })

  it('groups daily rows from one input and labels full days explicitly', () => {
    const groups = groupAvailabilityExceptions([
      {
        id: 'first',
        groupId: 'vacances',
        type: 'UNAVAILABLE',
        startsAt: new Date('2026-08-20T22:00:00.000Z'),
        endsAt: new Date('2026-08-21T22:00:00.000Z'),
        label: 'Vacances',
      },
      {
        id: 'second',
        groupId: 'vacances',
        type: 'UNAVAILABLE',
        startsAt: new Date('2026-08-21T22:00:00.000Z'),
        endsAt: new Date('2026-08-22T22:00:00.000Z'),
        label: 'Vacances',
      },
    ])

    expect(groups).toEqual([
      {
        groupId: 'vacances',
        type: 'UNAVAILABLE',
        label: 'Vacances',
        from: '2026-08-21',
        to: '2026-08-22',
        dayCount: 2,
        rowCount: 2,
        timeLabels: ['Journée entière'],
      },
    ])
  })

  it('detects real overlaps but accepts adjacent ranges', () => {
    const existing = [
      {
        dateKey: '2026-08-20',
        startMinute: 8 * 60,
        endMinute: 12 * 60,
      },
    ]
    expect(
      hasAvailabilityExceptionOverlap(
        [
          {
            dateKey: '2026-08-20',
            startMinute: 11 * 60,
            endMinute: 13 * 60,
          },
        ],
        existing,
      ),
    ).toBe(true)
    expect(
      hasAvailabilityExceptionOverlap(
        [
          {
            dateKey: '2026-08-20',
            startMinute: 12 * 60,
            endMinute: 14 * 60,
          },
        ],
        existing,
      ),
    ).toBe(false)
  })
})

/**
 * Une ouverture en plus et des vacances sont l'inverse l'une de l'autre : la
 * case du calendrier le dit par un mot, jamais par la seule couleur.
 */
describe('jours particuliers', () => {
  const CALENDAR = readFileSync(
    'src/components/admin/availability-exception-calendar.tsx',
    'utf8',
  )

  it('accorde le nom au nombre', () => {
    expect(getExceptionCountNoun(1, 'AVAILABLE')).toBe('ouverture')
    expect(getExceptionCountNoun(2, 'AVAILABLE')).toBe('ouvertures')
    expect(getExceptionCountNoun(1, 'UNAVAILABLE')).toBe('fermeture')
    expect(getExceptionCountNoun(3, 'UNAVAILABLE')).toBe('fermetures')
  })

  it('annonce le contenu complet de la cellule', () => {
    expect(describeExceptionDay('17 août 2026', 0, 0)).toBe('17 août 2026')
    expect(describeExceptionDay('17 août 2026', 1, 0)).toBe(
      '17 août 2026, 1 ouverture',
    )
    expect(describeExceptionDay('17 août 2026', 2, 3)).toBe(
      '17 août 2026, 2 ouvertures, 3 fermetures',
    )
  })

  it('écrit le mot de chaque jour, sans l’abréger ni le couper', () => {
    expect(CALENDAR).toContain('describeExceptionDay(')
    for (const word of ['Fermé', 'En partie', 'Ouvert'])
      expect(CALENDAR).toContain(`'${word}'`)
    expect(CALENDAR).not.toContain('truncate')
  })
})

describe('fermer par-dessus une pause', () => {
  const pause = {
    dateKey: '2026-08-10',
    startMinute: 600,
    endMinute: 630,
  }
  const day = { dateKey: '2026-08-10', startMinute: 0, endMinute: 1440 }

  it('ne refuse que ce qui est déjà entièrement fermé', () => {
    expect(isAlreadyClosed([day], [pause])).toBe(false)
    expect(isAlreadyClosed([pause], [day])).toBe(true)
    expect(isAlreadyClosed([day], [day])).toBe(true)
    // Un seul jour encore ouvert suffit.
    expect(
      isAlreadyClosed([day, { ...day, dateKey: '2026-08-11' }], [day]),
    ).toBe(false)
  })

  it('réunit deux fermetures qui se suivent', () => {
    const next = { ...pause, startMinute: 630, endMinute: 660 }
    const both = { ...pause, endMinute: 660 }
    expect(isAlreadyClosed([both], [next, pause])).toBe(true)
    expect(isAlreadyClosed([{ ...both, endMinute: 675 }], [next, pause])).toBe(
      false,
    )
  })
})

describe('rendez-vous pendant une fermeture', () => {
  const at = (visit: string, startsAt: string, endsAt: string) => ({
    visit,
    startsAt: new Date(startsAt),
    endsAt: new Date(endsAt),
  })
  const upcoming = [
    at('b', '2026-08-11T06:00:00Z', '2026-08-11T07:00:00Z'),
    at('a', '2026-08-10T06:00:00Z', '2026-08-10T07:00:00Z'),
    at('a', '2026-08-10T07:00:00Z', '2026-08-10T08:00:00Z'),
    at('c', '2026-08-10T12:00:00Z', '2026-08-10T13:00:00Z'),
  ]
  const day = (dateKey: string) => ({
    dateKey,
    startMinute: 0,
    endMinute: 1440,
  })

  it('compte les visites, pas les soins, jour par jour', () => {
    expect(
      countVisitsByDay(
        [day('2026-08-10'), day('2026-08-11'), day('2026-08-12')],
        upcoming,
      ),
    ).toEqual([
      { dateKey: '2026-08-10', count: 2 },
      { dateKey: '2026-08-11', count: 1 },
    ])
  })

  it('suit une fermeture jusqu’à minuit', () => {
    // « Fermer la journée » en cours de matinée : de 10 h 30 à minuit.
    const rest = toAvailabilityCalendarSegment({
      id: 'reste',
      groupId: 'reste',
      type: 'UNAVAILABLE',
      startsAt: new Date('2026-08-10T08:30:00Z'),
      endsAt: new Date('2026-08-10T22:00:00Z'),
      label: 'Absence',
    })
    expect(rest).toMatchObject({ startMinute: 630, endMinute: 1440 })
    expect(countVisitsByDay([rest], upcoming)).toEqual([
      { dateKey: '2026-08-10', count: 1 },
    ])
    const late = at('d', '2026-08-10T21:00:00Z', '2026-08-10T22:00:00Z')
    expect(countVisitsByDay([rest], [late])).toHaveLength(1)
  })

  it('ne retient que les heures fermées, à l’heure de Bulle', () => {
    // 8 h à 10 h à Bulle : une fermeture dès 10 h ne touche pas cette visite.
    const from10 = { ...day('2026-08-10'), startMinute: 600, endMinute: 660 }
    expect(countVisitsByDay([from10], upcoming)).toEqual([])
    expect(
      countVisitsByDay([{ ...from10, startMinute: 585 }], upcoming),
    ).toEqual([{ dateKey: '2026-08-10', count: 1 }])
  })
})
