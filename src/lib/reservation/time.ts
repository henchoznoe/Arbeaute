import { formatInTimeZone, fromZonedTime } from 'date-fns-tz'
import { RESERVATION_TIME_ZONE } from '@/lib/reservation/constants'

const DATE_PATTERN = /^\d{4}-\d{2}-\d{2}$/

export const isDateKey = (value: string): boolean => {
  if (!DATE_PATTERN.test(value)) return false
  const [year, month, day] = value.split('-').map(Number)
  const date = new Date(Date.UTC(year, month - 1, day))
  return (
    date.getUTCFullYear() === year &&
    date.getUTCMonth() === month - 1 &&
    date.getUTCDate() === day
  )
}

export const addLocalDays = (dateKey: string, amount: number): string => {
  if (!isDateKey(dateKey)) throw new Error('Invalid date')
  const [year, month, day] = dateKey.split('-').map(Number)
  const date = new Date(Date.UTC(year, month - 1, day + amount))
  return date.toISOString().slice(0, 10)
}

/** Liste inclusive des dates entre deux clés de date, dans l'ordre chronologique. */
export const getDateKeysInRange = (
  startDateKey: string,
  endDateKey: string,
): string[] => {
  if (!isDateKey(startDateKey) || !isDateKey(endDateKey))
    throw new Error('Invalid date')
  if (endDateKey < startDateKey) throw new Error('Invalid date range')
  const dateKeys: string[] = []
  for (let cursor = startDateKey; cursor <= endDateKey; ) {
    dateKeys.push(cursor)
    cursor = addLocalDays(cursor, 1)
  }
  return dateKeys
}

export const localDateMinuteToUtc = (dateKey: string, minute: number): Date => {
  if (!isDateKey(dateKey) || minute < 0 || minute > 24 * 60)
    throw new Error('Invalid local date-time')
  const hours = Math.floor(minute / 60)
    .toString()
    .padStart(2, '0')
  const minutes = (minute % 60).toString().padStart(2, '0')
  return fromZonedTime(
    `${dateKey}T${hours}:${minutes}:00`,
    RESERVATION_TIME_ZONE,
  )
}

export const getLocalDayBounds = (
  dateKey: string,
): { start: Date; end: Date } => ({
  start: localDateMinuteToUtc(dateKey, 0),
  end: localDateMinuteToUtc(addLocalDays(dateKey, 1), 0),
})

export const getLocalDayOfWeek = (dateKey: string): number => {
  if (!isDateKey(dateKey)) throw new Error('Invalid date')
  const [year, month, day] = dateKey.split('-').map(Number)
  return new Date(Date.UTC(year, month - 1, day)).getUTCDay()
}

export const getLocalDateKey = (date: Date): string =>
  formatInTimeZone(date, RESERVATION_TIME_ZONE, 'yyyy-MM-dd')

export const getLocalWeekStart = (anchorDateKey: string): string => {
  const dayOfWeek = getLocalDayOfWeek(anchorDateKey)
  const mondayOffset = dayOfWeek === 0 ? -6 : 1 - dayOfWeek
  return addLocalDays(anchorDateKey, mondayOffset)
}

export const getLocalWeekDateKeys = (anchorDateKey: string): string[] => {
  const monday = getLocalWeekStart(anchorDateKey)
  return Array.from({ length: 7 }, (_, index) => addLocalDays(monday, index))
}

/**
 * Dernier instant auquel le client peut déplacer ou annuler lui-même : 24
 * heures avant, sans compter le week-end. Même règle que `LocalTime.php`, qui
 * décide ; ici, elle sert à l'annoncer avant de réserver.
 */
export const getCustomerChangeDeadline = (startsAt: Date): Date => {
  const dateKey = getLocalDateKey(startsAt)
  const day = getLocalDayOfWeek(dateKey)
  // Un rendez-vous du week-end se compte depuis samedi 0 h.
  if (day === 6) return localDateMinuteToUtc(addLocalDays(dateKey, -1), 0)
  if (day === 0) return localDateMinuteToUtc(addLocalDays(dateKey, -2), 0)
  const [hours, minutes] = formatSlotTime(startsAt).split(':').map(Number)
  return localDateMinuteToUtc(
    addLocalDays(dateKey, day === 1 ? -3 : -1),
    hours * 60 + minutes,
  )
}

/**
 * Deux gabarits de date, et deux seulement.
 *
 * `fr-CH` fait insérer à ICU une virgule dès que le jour de la semaine et
 * l'année cohabitent — « lundi, 17 août 2026 » — et une autre devant l'heure
 * — « lun. 17 août 2026, 14:00 ». Ce n'est pas l'usage français, et surtout
 * cela donnait quatre écritures différentes d'une même date selon l'écran.
 * `normalizeFrenchDate` ramène tout le monde sur « lundi 17 août 2026 à 14:00 ».
 */
const normalizeFrenchDate = (formatted: string): string =>
  formatted.replace(/^(\S+),/, '$1').replace(/,\s(?=\d{1,2}:\d{2})/, ' à ')

const longDateParts = {
  timeZone: RESERVATION_TIME_ZONE,
  day: 'numeric',
  month: 'long',
  year: 'numeric',
} as const

const timeParts = { hour: '2-digit', minute: '2-digit' } as const

/** « 17 août 2026 ». */
export const formatDayDate = (date: Date): string =>
  new Intl.DateTimeFormat('fr-CH', longDateParts).format(date)

/** « lundi 17 août 2026 » — partout où la place ne manque pas. */
export const formatLongDate = (date: Date): string =>
  normalizeFrenchDate(
    new Intl.DateTimeFormat('fr-CH', {
      ...longDateParts,
      weekday: 'long',
    }).format(date),
  )

/** « lundi 17 août 2026 à 14:00 ». */
export const formatAppointmentDate = (date: Date): string =>
  normalizeFrenchDate(
    new Intl.DateTimeFormat('fr-CH', {
      ...longDateParts,
      weekday: 'long',
      ...timeParts,
    }).format(date),
  )

/** « lun. 17 août 2026 à 14:00 » — pour les listes, où chaque ligne compte. */
export const formatCompactMoment = (date: Date): string =>
  normalizeFrenchDate(
    new Intl.DateTimeFormat('fr-CH', {
      ...longDateParts,
      weekday: 'short',
      month: 'short',
      ...timeParts,
    }).format(date),
  )

/** « 17.08.26, 08:00 » : un instant du journal, en une ligne. */
export const formatShortMoment = (date: Date): string =>
  new Intl.DateTimeFormat('fr-CH', {
    timeZone: RESERVATION_TIME_ZONE,
    day: '2-digit',
    month: '2-digit',
    year: '2-digit',
    ...timeParts,
  }).format(date)

export const formatSlotTime = (date: Date): string =>
  formatInTimeZone(date, RESERVATION_TIME_ZONE, 'HH:mm')

/** « lundi 28 décembre à 14:00 », sans l'année : pour ce qui arrive bientôt. */
export const formatUpcomingMoment = (date: Date): string => {
  const day = new Intl.DateTimeFormat('fr-CH', {
    timeZone: RESERVATION_TIME_ZONE,
    weekday: 'long',
    day: 'numeric',
    month: 'long',
  }).format(date)
  return `${normalizeFrenchDate(day)} à ${formatSlotTime(date)}`
}
