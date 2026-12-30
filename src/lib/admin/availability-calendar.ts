import { formatInTimeZone } from 'date-fns-tz'
import type { AvailabilityExceptionType } from '@/lib/admin/types'
import { RESERVATION_TIME_ZONE } from '@/lib/reservation/constants'
import {
  addLocalDays,
  getLocalDateKey,
  getLocalDayBounds,
  getLocalDayOfWeek,
  isDateKey,
} from '@/lib/reservation/time'

export interface AvailabilityExceptionInput {
  id: string
  groupId: string
  type: AvailabilityExceptionType
  startsAt: Date
  endsAt: Date
  label: string | null
}

export interface AvailabilityCalendarSegment {
  id: string
  groupId: string
  dateKey: string
  type: AvailabilityExceptionType
  startMinute: number
  endMinute: number
  label: string | null
  allDay: boolean
}

export interface AvailabilityExceptionGroup {
  groupId: string
  type: AvailabilityExceptionType
  label: string | null
  from: string
  to: string
  dayCount: number
  rowCount: number
  timeLabels: string[]
}

const MONTH_PATTERN = /^\d{4}-\d{2}$/

const isMonthKey = (value: string): boolean =>
  MONTH_PATTERN.test(value) && isDateKey(`${value}-01`)

export const addLocalMonths = (monthKey: string, amount: number): string => {
  if (!isMonthKey(monthKey)) throw new Error('Invalid month')
  const [year, month] = monthKey.split('-').map(Number)
  return new Date(Date.UTC(year, month - 1 + amount, 1))
    .toISOString()
    .slice(0, 7)
}

export const getMonthCalendarDateKeys = (monthKey: string): string[] => {
  if (!isMonthKey(monthKey)) throw new Error('Invalid month')
  const first = `${monthKey}-01`
  const mondayOffset =
    getLocalDayOfWeek(first) === 0 ? -6 : 1 - getLocalDayOfWeek(first)
  const gridStart = addLocalDays(first, mondayOffset)
  return Array.from({ length: 42 }, (_, index) =>
    addLocalDays(gridStart, index),
  )
}

const minuteInLocalDay = (date: Date): number =>
  Number(formatInTimeZone(date, RESERVATION_TIME_ZONE, 'H')) * 60 +
  Number(formatInTimeZone(date, RESERVATION_TIME_ZONE, 'm'))

/** Une fin à minuit appartient encore à la journée qu'elle termine. */
const endMinuteInLocalDay = (end: Date, dateKey: string): number =>
  getLocalDateKey(end) === dateKey ? minuteInLocalDay(end) : 24 * 60

export const toAvailabilityCalendarSegment = (
  exception: AvailabilityExceptionInput,
): AvailabilityCalendarSegment => {
  const dateKey = getLocalDateKey(exception.startsAt)
  const bounds = getLocalDayBounds(dateKey)
  const allDay =
    exception.startsAt.getTime() === bounds.start.getTime() &&
    exception.endsAt.getTime() === bounds.end.getTime()
  return {
    id: exception.id,
    groupId: exception.groupId,
    dateKey,
    type: exception.type,
    startMinute: allDay ? 0 : minuteInLocalDay(exception.startsAt),
    endMinute: endMinuteInLocalDay(exception.endsAt, dateKey),
    label: exception.label,
    allDay,
  }
}

const minuteLabel = (minute: number): string =>
  `${String(Math.floor(minute / 60)).padStart(2, '0')}:${String(
    minute % 60,
  ).padStart(2, '0')}`

export const groupAvailabilityExceptions = (
  exceptions: AvailabilityExceptionInput[],
): AvailabilityExceptionGroup[] => {
  const grouped = new Map<string, AvailabilityCalendarSegment[]>()
  for (const exception of exceptions) {
    const segment = toAvailabilityCalendarSegment(exception)
    grouped.set(segment.groupId, [
      ...(grouped.get(segment.groupId) ?? []),
      segment,
    ])
  }
  return [...grouped.entries()]
    .map(([groupId, segments]) => {
      const sorted = segments.sort(
        (first, second) =>
          first.dateKey.localeCompare(second.dateKey) ||
          first.startMinute - second.startMinute,
      )
      const dateKeys = [...new Set(sorted.map(segment => segment.dateKey))]
      const timeLabels = [
        ...new Set(
          sorted.map(segment =>
            segment.allDay
              ? 'Journée entière'
              : `${minuteLabel(segment.startMinute)}–${minuteLabel(segment.endMinute)}`,
          ),
        ),
      ]
      const first = sorted[0]
      return {
        groupId,
        type: first?.type ?? 'UNAVAILABLE',
        label: first?.label ?? null,
        from: dateKeys[0] ?? '',
        to: dateKeys.at(-1) ?? '',
        dayCount: dateKeys.length,
        rowCount: sorted.length,
        timeLabels,
      }
    })
    .sort((first, second) => first.from.localeCompare(second.from))
}

type DayRange = Pick<
  AvailabilityCalendarSegment,
  'dateKey' | 'startMinute' | 'endMinute'
>

const overlaps = (first: DayRange, second: DayRange): boolean =>
  first.dateKey === second.dateKey &&
  first.startMinute < second.endMinute &&
  first.endMinute > second.startMinute

export const hasAvailabilityExceptionOverlap = (
  proposed: DayRange[],
  existing: DayRange[],
): boolean =>
  proposed.some(candidate =>
    existing.some(exception => overlaps(candidate, exception)),
  )

/** Ces heures sont-elles toutes fermées d'avance ? Même règle que l'API. */
export const isAlreadyClosed = (
  proposed: DayRange[],
  closures: DayRange[],
): boolean =>
  proposed.every(range => {
    let closedUntil = range.startMinute
    for (const closure of closures
      .filter(item => overlaps(range, item))
      .sort((first, second) => first.startMinute - second.startMinute)) {
      if (closure.startMinute > closedUntil) return false
      closedUntil = Math.max(closedUntil, closure.endMinute)
    }
    return closedUntil >= range.endMinute
  })

export interface UpcomingVisit {
  visit: string
  startsAt: Date
  endsAt: Date
}

/** Les rendez-vous pendant ces heures, par jour ; un jour sans n'y est pas. */
export const countVisitsByDay = (
  ranges: DayRange[],
  upcoming: UpcomingVisit[],
): { dateKey: string; count: number }[] => {
  const byDay = new Map<string, Set<string>>()
  for (const { visit, startsAt, endsAt } of upcoming) {
    const dateKey = getLocalDateKey(startsAt)
    const service = {
      dateKey,
      startMinute: minuteInLocalDay(startsAt),
      endMinute: endMinuteInLocalDay(endsAt, dateKey),
    }
    if (!ranges.some(range => overlaps(range, service))) continue
    byDay.set(dateKey, (byDay.get(dateKey) ?? new Set()).add(visit))
  }
  return [...byDay]
    .map(([dateKey, visits]) => ({ dateKey, count: visits.size }))
    .sort((first, second) => first.dateKey.localeCompare(second.dateKey))
}

type AvailabilityExceptionKind = AvailabilityCalendarSegment['type']

const exceptionKindNouns: Record<AvailabilityExceptionKind, string> = {
  AVAILABLE: 'ouverture',
  UNAVAILABLE: 'fermeture',
}

/** Le nom de ce qu'un jour particulier ajoute ou retire. */
export const getExceptionCountNoun = (
  count: number,
  kind: AvailabilityExceptionKind,
): string => `${exceptionKindNouns[kind]}${count > 1 ? 's' : ''}`

const describeExceptionCount = (
  count: number,
  kind: AvailabilityExceptionKind,
): string => `${count} ${getExceptionCountNoun(count, kind)}`

/** Ce que la cellule annonce en entier aux technologies d'assistance. */
export const describeExceptionDay = (
  dateLabel: string,
  openings: number,
  closures: number,
): string =>
  [
    dateLabel,
    ...(openings > 0 ? [describeExceptionCount(openings, 'AVAILABLE')] : []),
    ...(closures > 0 ? [describeExceptionCount(closures, 'UNAVAILABLE')] : []),
  ].join(', ')
