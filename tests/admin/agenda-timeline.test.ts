import { describe, expect, it } from 'vitest'
import {
  addMinutesToTime,
  assignTimelineLanes,
  buildAdminTimelineDay,
  formatTimelineMinute,
  getFreeTimelineRuns,
  getFreeTimelineStarts,
  getQuickAddTouchPadding,
  getTimelinePauses,
  getWeekTimelineBounds,
  isAdminAppointmentTime,
  MINIMUM_TOUCH_TARGET_PX,
  QUICK_ADD_STEP_MINUTES,
} from '@/lib/admin/agenda-timeline'
import type { AppointmentMarkers } from '@/lib/admin/markers'

const noMarkers: AppointmentMarkers = {
  allergies: false,
  comment: false,
  consentForm: false,
  firstVisit: false,
  absences: 0,
  notes: false,
}

const buildDay = (
  overrides: Partial<Parameters<typeof buildAdminTimelineDay>[0]> = {},
) =>
  buildAdminTimelineDay({
    dateKey: '2026-08-10',
    today: '2026-08-10',
    label: 'lundi 10 août',
    shortLabel: 'Lu',
    weekly: [{ dayOfWeek: 1, startMinute: 8 * 60, endMinute: 18 * 60 }],
    exceptions: [],
    appointments: [],
    ...overrides,
  })

describe('pauses de la journée', () => {
  const closure = (startsAt: string, endsAt: string) => ({
    id: startsAt,
    type: 'UNAVAILABLE' as const,
    startsAt: new Date(startsAt),
    endsAt: new Date(endsAt),
    label: 'Pause',
  })

  it('ne montre que les vacances quand elles couvrent une pause', () => {
    const pause = closure(
      '2026-08-10T10:00:00.000Z',
      '2026-08-10T11:00:00.000Z',
    )
    const vacation = {
      ...closure('2026-08-09T22:00:00.000Z', '2026-08-10T22:00:00.000Z'),
      label: 'Vacances',
    }
    const labels = (...exceptions: (typeof pause)[]) =>
      buildDay({ exceptions }).exceptions.map(({ label }) => label)

    expect(labels(pause, vacation)).toEqual(['Vacances'])
    expect(labels(vacation, { ...vacation, id: 'deux' })).toEqual(['Vacances'])
  })

  it('montre une pause, et borne une fermeture aux heures ouvertes', () => {
    const minutes = (startsAt: string, endsAt: string) =>
      getTimelinePauses(
        buildDay({ exceptions: [closure(startsAt, endsAt)] }),
      ).map(({ startMinute, endMinute }) => [startMinute, endMinute])

    expect(
      minutes('2026-08-10T10:00:00.000Z', '2026-08-10T11:00:00.000Z'),
    ).toEqual([[720, 780]])
    expect(
      minutes('2026-08-09T22:00:00.000Z', '2026-08-10T22:00:00.000Z'),
    ).toEqual([[480, 1080]])
    // 20 h : l'institut est déjà fermé, il n'y a rien à dire.
    expect(
      minutes('2026-08-10T18:00:00.000Z', '2026-08-10T19:00:00.000Z'),
    ).toEqual([])
  })

  it('propose une heure de pause sans passer minuit', () => {
    expect(addMinutesToTime('12:15', 60)).toBe('13:15')
    expect(addMinutesToTime('23:30', 60)).toBe('23:45')
  })
})

describe('admin daily timeline', () => {
  it('selects today and merges an exceptional opening in memory', () => {
    const day = buildDay({
      weekly: [{ dayOfWeek: 1, startMinute: 8 * 60, endMinute: 12 * 60 }],
      exceptions: [
        {
          id: 'opening',
          type: 'AVAILABLE',
          startsAt: new Date('2026-08-10T10:00:00.000Z'),
          endsAt: new Date('2026-08-10T14:00:00.000Z'),
          label: 'Après-midi',
        },
      ],
    })

    expect(day.isToday).toBe(true)
    expect(day.dayNumber).toBe('10')
    expect(day.openings).toEqual([{ startMinute: 480, endMinute: 960 }])
  })

  it('removes closures and appointments from tappable free spaces', () => {
    const day = buildDay({
      exceptions: [
        {
          id: 'closure',
          type: 'UNAVAILABLE',
          startsAt: new Date('2026-08-10T10:00:00.000Z'),
          endsAt: new Date('2026-08-10T11:00:00.000Z'),
          label: 'Pause',
        },
      ],
      appointments: [
        {
          id: 'appointment',
          startsAt: new Date('2026-08-10T08:00:00.000Z'),
          endsAt: new Date('2026-08-10T09:00:00.000Z'),
          customerName: 'Arzu Test',
          customerPhone: null,
          customerId: null,
          serviceLabel: 'Soin visage',
          source: 'ADMIN',
          status: 'CONFIRMED',
          markers: noMarkers,
        },
      ],
    })
    const freeStarts = getFreeTimelineStarts(day)

    expect(freeStarts).toContain(8 * 60)
    // Tout contre le rendez-vous de 10:00 à 11:00, avant comme après.
    expect(freeStarts).toContain(9 * 60 + 45)
    expect(freeStarts).not.toContain(10 * 60)
    expect(freeStarts).toContain(11 * 60)
    expect(freeStarts).not.toContain(12 * 60)
    expect(freeStarts).toContain(13 * 60)
  })

  it('proposes a start every quarter of an hour', () => {
    const day = buildDay({
      weekly: [{ dayOfWeek: 1, startMinute: 8 * 60, endMinute: 9 * 60 }],
    })

    expect(getFreeTimelineStarts(day)).toEqual([
      8 * 60,
      8 * 60 + 15,
      8 * 60 + 30,
      8 * 60 + 45,
    ])
  })

  it('flags every appointment involved in a visual overlap', () => {
    const common = {
      customerPhone: null,
      customerId: null,
      serviceLabel: 'Soin',
      source: 'PUBLIC' as const,
      status: 'CONFIRMED' as const,
      markers: noMarkers,
    }
    const day = buildDay({
      appointments: [
        {
          ...common,
          id: 'first',
          startsAt: new Date('2026-08-10T08:00:00.000Z'),
          endsAt: new Date('2026-08-10T09:00:00.000Z'),
          customerName: 'Première cliente',
        },
        {
          ...common,
          id: 'second',
          startsAt: new Date('2026-08-10T08:45:00.000Z'),
          endsAt: new Date('2026-08-10T09:30:00.000Z'),
          customerName: 'Deuxième cliente',
        },
      ],
    })

    expect(
      day.appointments.map(appointment => appointment.hasVisualOverlap),
    ).toEqual([true, true])
  })

  it('clips an appointment that started the day before', () => {
    const day = buildDay({
      weekly: [],
      appointments: [
        {
          id: 'night',
          startsAt: new Date('2026-08-09T21:45:00.000Z'),
          endsAt: new Date('2026-08-09T23:00:00.000Z'),
          customerName: 'Cliente tardive',
          customerPhone: null,
          customerId: null,
          serviceLabel: 'Soin',
          source: 'PUBLIC',
          status: 'CONFIRMED',
          markers: noMarkers,
        },
      ],
    })

    expect(day.appointments[0].startMinute).toBe(0)
    expect(day.appointments[0].endMinute).toBe(60)
    expect(day.timelineStartMinute).toBe(0)
  })

  it('formats and validates quarter-hour query values', () => {
    expect(formatTimelineMinute(9 * 60 + 30)).toBe('09:30')
    expect(isAdminAppointmentTime('09:30')).toBe(true)
    expect(isAdminAppointmentTime('09:07')).toBe(false)
    expect(isAdminAppointmentTime('24:00')).toBe(false)
  })

  describe('visites de plusieurs soins', () => {
    const service = (
      id: string,
      start: string,
      end: string,
      visitId: string | null = 'visit',
      status: 'CONFIRMED' | 'NO_SHOW' = 'CONFIRMED',
    ) => {
      const startsAt = new Date(`2026-08-10T${start}:00.000Z`)
      const endsAt = new Date(`2026-08-10T${end}:00.000Z`)
      return {
        id,
        visitId,
        startsAt,
        endsAt,
        customerName: 'Anna Test',
        customerPhone: null,
        customerId: null,
        serviceLabel: id,
        source: 'PUBLIC' as const,
        status,
        markers: noMarkers,
      }
    }
    const links = (appointments: ReturnType<typeof service>[]) =>
      buildDay({ appointments }).appointments.map(appointment => [
        appointment.id,
        appointment.visitLink,
        appointment.nextInVisitId,
      ])

    it('relie trois soins qui se suivent', () => {
      expect(
        links([
          service('a', '08:00', '08:20'),
          service('b', '08:20', '09:00'),
          service('c', '09:00', '09:30'),
        ]),
      ).toEqual([
        ['a', 'start', 'b'],
        ['b', 'middle', 'c'],
        ['c', 'end', null],
      ])
    })

    it('laisse seul un soin seul, même à côté d’un autre', () => {
      expect(
        links([
          service('a', '08:00', '08:30', null),
          service('b', '08:30', '09:00', null),
          service('c', '09:00', '09:30'),
        ]).map(([, link]) => link),
      ).toEqual(['none', 'none', 'none'])
    })

    it('garde le lien par-dessus un trou, sauf si un autre rendez-vous s’y glisse', () => {
      const first = service('a', '08:00', '08:30')
      const last = service('c', '09:00', '09:30')
      expect(links([first, last]).map(([, link]) => link)).toEqual([
        'start',
        'end',
      ])
      expect(
        links([first, service('x', '08:30', '09:00', null), last]).map(
          ([, link]) => link,
        ),
      ).toEqual(['none', 'none', 'none'])
    })

    it('garde le lien quand un autre rendez-vous est superposé au premier soin', () => {
      const first = service('a', '08:00', '08:30')
      const other = service('x', '08:15', '08:45', null)
      const shape = (appointments: ReturnType<typeof service>[]) =>
        links(appointments).map(([, link]) => link)
      expect(shape([first, other, service('b', '08:30', '09:00')])).toEqual([
        'start',
        'none',
        'end',
      ])
      expect(shape([first, other, service('b', '09:00', '09:30')])).toEqual([
        'start',
        'none',
        'end',
      ])
    })

    it('ne relie que les soins confirmés', () => {
      expect(
        links([
          service('a', '08:00', '08:30'),
          service('b', '08:30', '09:00', 'visit', 'NO_SHOW'),
        ]).map(([, link]) => link),
      ).toEqual(['none', 'none'])
    })
  })

  it('shows a completed appointment without keeping its slot occupied', () => {
    const day = buildDay({
      appointments: [
        {
          id: 'completed',
          startsAt: new Date('2026-08-10T08:00:00.000Z'),
          endsAt: new Date('2026-08-10T09:00:00.000Z'),
          customerName: 'Cliente terminée',
          customerPhone: null,
          customerId: null,
          serviceLabel: 'Soin',
          source: 'PUBLIC',
          status: 'COMPLETED',
          markers: noMarkers,
        },
      ],
    })

    expect(day.appointments[0]?.status).toBe('COMPLETED')
    expect(getFreeTimelineStarts(day)).toContain(10 * 60)
  })
})

describe('grille hebdomadaire de bureau', () => {
  const day = (
    startMinute: number,
    endMinute: number,
  ): Parameters<typeof getWeekTimelineBounds>[0][number] =>
    ({
      timelineStartMinute: startMinute,
      timelineEndMinute: endMinute,
    }) as Parameters<typeof getWeekTimelineBounds>[0][number]

  it('donne une échelle commune, même quand une journée est vide', () => {
    // Sans bornes communes, 10:00 ne serait pas à la même hauteur d'une
    // colonne à l'autre et la grille ne se lirait plus en travers.
    expect(
      getWeekTimelineBounds([
        day(8 * 60, 18 * 60),
        day(7 * 60, 12 * 60),
        day(9 * 60, 20 * 60),
      ]),
    ).toEqual({ startMinute: 7 * 60, endMinute: 20 * 60 })
  })

  it('retombe sur la journée par défaut quand rien n’est affiché', () => {
    expect(getWeekTimelineBounds([])).toEqual({
      startMinute: 8 * 60,
      endMinute: 18 * 60,
    })
  })

  it('laisse une colonne entière aux rendez-vous qui ne se croisent pas', () => {
    expect(
      assignTimelineLanes([
        { startMinute: 540, endMinute: 600 },
        { startMinute: 600, endMinute: 660 },
      ]),
    ).toEqual([
      { lane: 0, laneCount: 1 },
      { lane: 0, laneCount: 1 },
    ])
  })

  it('partage la largeur entre deux rendez-vous superposés', () => {
    expect(
      assignTimelineLanes([
        { startMinute: 540, endMinute: 660 },
        { startMinute: 600, endMinute: 720 },
      ]),
    ).toEqual([
      { lane: 0, laneCount: 2 },
      { lane: 1, laneCount: 2 },
    ])
  })

  it('donne la même largeur à toute une grappe de superpositions', () => {
    // Les trois se recouvrent de proche en proche : leur donner des largeurs
    // différentes désalignerait les blocs au sein d'une même tranche.
    const lanes = assignTimelineLanes([
      { startMinute: 540, endMinute: 660 },
      { startMinute: 570, endMinute: 690 },
      { startMinute: 600, endMinute: 720 },
    ])
    expect(lanes.map(entry => entry.lane)).toEqual([0, 1, 2])
    expect(lanes.every(entry => entry.laneCount === 3)).toBe(true)
  })

  it('rend son rang à un créneau libéré au sein d’une grappe', () => {
    // Le troisième commence après la fin du premier : il reprend sa colonne
    // plutôt que d'en ouvrir une nouvelle.
    const lanes = assignTimelineLanes([
      { startMinute: 540, endMinute: 600 },
      { startMinute: 570, endMinute: 720 },
      { startMinute: 600, endMinute: 660 },
    ])
    expect(lanes.map(entry => entry.lane)).toEqual([0, 1, 0])
    expect(lanes.every(entry => entry.laneCount === 2)).toBe(true)
  })

  it('conserve l’ordre d’entrée quel que soit l’ordre chronologique', () => {
    const lanes = assignTimelineLanes([
      { startMinute: 600, endMinute: 720 },
      { startMinute: 540, endMinute: 660 },
    ])
    expect(lanes).toEqual([
      { lane: 1, laneCount: 2 },
      { lane: 0, laneCount: 2 },
    ])
  })
})

/**
 * Les zones de pré-remplissage faisaient 16,5 px sur la semaine et 22,5 px sur
 * la journée : les seuls gestes de l'agenda qu'on ne pouvait pas viser au
 * doigt, et ce sont précisément ceux qu'on annonce comme le moyen rapide
 * d'ajouter un rendez-vous à une heure précise.
 */
describe('cible tactile des bandes de pré-remplissage', () => {
  const bounds = { startMinute: 480, endMinute: 1080 }
  const height = (
    minute: number,
    freeStarts: number[],
    pixelsPerMinute: number,
  ): number => {
    const touch = getQuickAddTouchPadding(
      minute,
      freeStarts,
      bounds,
      pixelsPerMinute,
    )
    return QUICK_ADD_STEP_MINUTES * pixelsPerMinute + touch.top + touch.bottom
  }

  it.each([
    ['la semaine', 1.1],
    ['la journée', 1.5],
  ])('donne 44 px à une bande isolée sur %s', (_name, pixelsPerMinute) => {
    expect(height(600, [600], pixelsPerMinute)).toBeCloseTo(
      MINIMUM_TOUCH_TARGET_PX,
    )
  })

  it('n’empiète jamais sur la bande voisine', () => {
    // Trois quarts d'heure d'affilée : celle du milieu n'a nulle part où
    // s'étendre, et la place n'existe tout simplement pas.
    const run = [600, 615, 630]
    const touch = getQuickAddTouchPadding(615, run, bounds, 1.5)
    expect(touch).toEqual({ top: 0, bottom: 0 })

    // Les deux extrémités ne débordent que du côté libre.
    expect(getQuickAddTouchPadding(600, run, bounds, 1.5).bottom).toBe(0)
    expect(getQuickAddTouchPadding(630, run, bounds, 1.5).top).toBe(0)
  })

  it('ne déborde pas hors de la chronologie', () => {
    const first = getQuickAddTouchPadding(
      bounds.startMinute,
      [bounds.startMinute],
      bounds,
      1.5,
    )
    expect(first.top).toBe(0)

    const last = bounds.endMinute - QUICK_ADD_STEP_MINUTES
    expect(getQuickAddTouchPadding(last, [last], bounds, 1.5).bottom).toBe(0)
  })

  it('ne rétrécit pas une bande déjà assez haute', () => {
    expect(getQuickAddTouchPadding(600, [600], bounds, 4)).toEqual({
      top: 0,
      bottom: 0,
    })
  })
})

describe('plages libres de la journée', () => {
  const day = buildAdminTimelineDay({
    dateKey: '2026-08-13',
    today: '2026-08-13',
    label: 'jeudi 13 août',
    shortLabel: 'Je',
    weekly: [
      { dayOfWeek: 4, startMinute: 8 * 60, endMinute: 10 * 60 },
      { dayOfWeek: 4, startMinute: 13 * 60, endMinute: 14 * 60 },
    ],
    exceptions: [],
    appointments: [],
  })

  it('réunit les quarts d’heure qui se suivent', () => {
    expect(getFreeTimelineRuns(day)).toEqual([
      { startMinute: 8 * 60, endMinute: 10 * 60 },
      { startMinute: 13 * 60, endMinute: 14 * 60 },
    ])
  })

  it('retire le temps déjà passé', () => {
    expect(getFreeTimelineRuns(day, 9 * 60 + 5)).toEqual([
      { startMinute: 9 * 60 + 15, endMinute: 10 * 60 },
      { startMinute: 13 * 60, endMinute: 14 * 60 },
    ])
  })
})
