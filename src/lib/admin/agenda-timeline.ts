import { formatInTimeZone } from 'date-fns-tz'
import { findAppointmentConflicts } from '@/lib/admin/conflicts'
import type { AppointmentMarkers } from '@/lib/admin/markers'
import type { AppointmentStatus } from '@/lib/admin/types'
import { RESERVATION_TIME_ZONE } from '@/lib/reservation/constants'
import { getLocalDayBounds, getLocalDayOfWeek } from '@/lib/reservation/time'

export interface TimelineInterval {
  startMinute: number
  endMinute: number
}

interface AdminTimelineException extends TimelineInterval {
  id: string
  type: 'AVAILABLE' | 'UNAVAILABLE'
  label: string | null
}

interface AdminTimelineAppointment extends TimelineInterval {
  id: string
  visitId: string | null
  /** Place parmi les soins confirmés d'une même visite qui se suivent. */
  visitLink: 'none' | 'start' | 'middle' | 'end'
  /** Le soin qui suit dans la visite, s'il est relié à celui-ci. */
  nextInVisitId: string | null
  startsAt: Date
  customerName: string
  customerPhone: string | null
  /** `null` pour les rendez-vous anciens que rien ne rattache à un client. */
  customerId: string | null
  serviceLabel: string
  source: 'PUBLIC' | 'ADMIN'
  status: AppointmentStatus
  markers: AppointmentMarkers
  conflicts: { appointmentId: string }[]
  hasVisualOverlap: boolean
}

export interface AdminTimelineDay {
  dateKey: string
  dayOfWeek: number
  label: string
  shortLabel: string
  dayNumber: string
  isToday: boolean
  openings: TimelineInterval[]
  exceptions: AdminTimelineException[]
  appointments: AdminTimelineAppointment[]
  timelineStartMinute: number
  timelineEndMinute: number
}

interface WeeklyRangeInput extends TimelineInterval {
  dayOfWeek: number
}

interface ExceptionInput {
  id: string
  type: 'AVAILABLE' | 'UNAVAILABLE'
  startsAt: Date
  endsAt: Date
  label: string | null
}

interface AppointmentInput {
  id: string
  visitId?: string | null
  startsAt: Date
  endsAt: Date
  customerName: string
  customerPhone: string | null
  customerId: string | null
  serviceLabel: string
  source: 'PUBLIC' | 'ADMIN'
  status: AppointmentStatus
  markers: AppointmentMarkers
}

interface BuildTimelineDayOptions {
  dateKey: string
  today: string
  label: string
  shortLabel: string
  weekly: WeeklyRangeInput[]
  exceptions: ExceptionInput[]
  appointments: AppointmentInput[]
}

const MINUTES_PER_DAY = 24 * 60
const DEFAULT_START_MINUTE = 8 * 60
const DEFAULT_END_MINUTE = 18 * 60

const mergeMinuteIntervals = (
  intervals: TimelineInterval[],
): TimelineInterval[] => {
  const sorted = intervals
    .filter(interval => interval.startMinute < interval.endMinute)
    .sort((first, second) => first.startMinute - second.startMinute)
  const merged: TimelineInterval[] = []
  for (const interval of sorted) {
    const previous = merged.at(-1)
    if (!previous || interval.startMinute > previous.endMinute)
      merged.push({ ...interval })
    else if (interval.endMinute > previous.endMinute)
      previous.endMinute = interval.endMinute
  }
  return merged
}

const overlaps = (first: TimelineInterval, second: TimelineInterval): boolean =>
  first.startMinute < second.endMinute && first.endMinute > second.startMinute

const minuteInDay = (date: Date, dateKey: string): number => {
  const { start, end } = getLocalDayBounds(dateKey)
  if (date <= start) return 0
  if (date >= end) return MINUTES_PER_DAY
  return (
    Number(formatInTimeZone(date, RESERVATION_TIME_ZONE, 'H')) * 60 +
    Number(formatInTimeZone(date, RESERVATION_TIME_ZONE, 'm'))
  )
}

const getTimelineBounds = (
  openings: TimelineInterval[],
  appointments: AdminTimelineAppointment[],
): TimelineInterval => {
  const relevant: TimelineInterval[] = [...openings, ...appointments]
  if (!relevant.length)
    return {
      startMinute: DEFAULT_START_MINUTE,
      endMinute: DEFAULT_END_MINUTE,
    }

  const earliest = Math.min(...relevant.map(interval => interval.startMinute))
  const latest = Math.max(...relevant.map(interval => interval.endMinute))
  return {
    startMinute: Math.floor(earliest / 60) * 60,
    endMinute: Math.ceil(latest / 60) * 60,
  }
}

/**
 * Chaque soin confirmé et le suivant de sa visite. Un trou ne coupe pas le
 * lien ; un autre rendez-vous qui commence dans ce trou, si. Superposé au
 * premier soin, il ne s'est pas glissé entre les deux.
 */
const linkVisits = (
  appointments: (TimelineInterval & {
    id: string
    visitId: string | null
    status: AppointmentStatus
  })[],
): Map<string, string> => {
  const confirmed = appointments
    .filter(appointment => appointment.status === 'CONFIRMED')
    .sort((first, second) => first.startMinute - second.startMinute)
  const links = new Map<string, string>()
  for (const [index, current] of confirmed.entries()) {
    const next = confirmed
      .slice(index + 1)
      .find(other => current.visitId && other.visitId === current.visitId)
    const cut = confirmed.some(
      other =>
        next &&
        other.startMinute >= current.endMinute &&
        other.startMinute < next.startMinute,
    )
    if (next && !cut) links.set(current.id, next.id)
  }
  return links
}

/** Une pause pendant des vacances n'apprend plus rien : seules elles se montrent. */
const withoutCoveredClosures = (
  exceptions: ExceptionInput[],
): ExceptionInput[] =>
  exceptions.filter(
    (exception, index) =>
      exception.type !== 'UNAVAILABLE' ||
      !exceptions.some((other, otherIndex) => {
        if (other.type !== 'UNAVAILABLE' || otherIndex === index) return false
        const covers =
          other.startsAt <= exception.startsAt &&
          other.endsAt >= exception.endsAt
        const same =
          other.startsAt.getTime() === exception.startsAt.getTime() &&
          other.endsAt.getTime() === exception.endsAt.getTime()
        // De deux périodes identiques, la première reste.
        return covers && (!same || otherIndex < index)
      }),
  )

export const buildAdminTimelineDay = ({
  dateKey,
  today,
  label,
  shortLabel,
  weekly,
  exceptions,
  appointments,
}: BuildTimelineDayOptions): AdminTimelineDay => {
  const { start, end } = getLocalDayBounds(dateKey)
  const dailyExceptions = withoutCoveredClosures(
    exceptions.filter(
      exception => exception.startsAt < end && exception.endsAt > start,
    ),
  ).map(exception => ({
    id: exception.id,
    type: exception.type,
    label: exception.label,
    startMinute: minuteInDay(exception.startsAt, dateKey),
    endMinute: minuteInDay(exception.endsAt, dateKey),
  }))
  const openings = mergeMinuteIntervals([
    ...weekly
      .filter(range => range.dayOfWeek === getLocalDayOfWeek(dateKey))
      .map(range => ({
        startMinute: range.startMinute,
        endMinute: range.endMinute,
      })),
    ...dailyExceptions.filter(exception => exception.type === 'AVAILABLE'),
  ])
  const mappedAppointments = appointments
    .filter(
      appointment => appointment.startsAt < end && appointment.endsAt > start,
    )
    .map(appointment => ({
      id: appointment.id,
      visitId: appointment.visitId ?? null,
      startsAt: appointment.startsAt,
      startMinute: minuteInDay(appointment.startsAt, dateKey),
      endMinute: minuteInDay(appointment.endsAt, dateKey),
      customerName: appointment.customerName,
      customerPhone: appointment.customerPhone,
      customerId: appointment.customerId,
      serviceLabel: appointment.serviceLabel,
      source: appointment.source,
      status: appointment.status,
      markers: appointment.markers,
      hasVisualOverlap: false,
    }))
  const conflicts = findAppointmentConflicts(appointments)
  const visitLinks = linkVisits(mappedAppointments)
  const linkedToPrevious = new Set(visitLinks.values())
  const timelineAppointments = mappedAppointments.map(appointment => {
    const nextInVisitId = visitLinks.get(appointment.id) ?? null
    const hasPrevious = linkedToPrevious.has(appointment.id)
    const related = conflicts.filter(
      conflict =>
        (conflict.firstId === appointment.id ||
          conflict.secondId === appointment.id) &&
        conflict.startsAt < end &&
        conflict.endsAt > start,
    )
    return {
      ...appointment,
      nextInVisitId,
      visitLink: hasPrevious
        ? nextInVisitId
          ? ('middle' as const)
          : ('end' as const)
        : nextInVisitId
          ? ('start' as const)
          : ('none' as const),
      hasVisualOverlap: related.length > 0,
      conflicts: related.map(conflict => ({
        appointmentId:
          conflict.firstId === appointment.id
            ? conflict.secondId
            : conflict.firstId,
      })),
    }
  })
  const bounds = getTimelineBounds(openings, timelineAppointments)

  return {
    dateKey,
    dayOfWeek: getLocalDayOfWeek(dateKey),
    label,
    shortLabel,
    dayNumber: dateKey.slice(-2).replace(/^0/, ''),
    isToday: dateKey === today,
    openings,
    exceptions: dailyExceptions,
    appointments: timelineAppointments,
    timelineStartMinute: bounds.startMinute,
    timelineEndMinute: bounds.endMinute,
  }
}

/**
 * L'échelle commune à toutes les colonnes de la semaine.
 *
 * Chaque journée calcule ses propres bornes, ce qui convient à l'écran mobile
 * où l'on n'en regarde qu'une. Côte à côte, il faut au contraire une seule
 * échelle : sans quoi 10:00 ne serait pas à la même hauteur d'un jour à
 * l'autre, et la grille ne se lirait plus en travers.
 */
export const getWeekTimelineBounds = (
  days: AdminTimelineDay[],
): TimelineInterval => {
  if (!days.length)
    return {
      startMinute: DEFAULT_START_MINUTE,
      endMinute: DEFAULT_END_MINUTE,
    }
  return {
    startMinute: Math.min(...days.map(day => day.timelineStartMinute)),
    endMinute: Math.max(...days.map(day => day.timelineEndMinute)),
  }
}

export interface TimelineLane {
  /** Rang du rendez-vous parmi ceux qui occupent la même tranche. */
  lane: number
  /** Nombre de rangs à se partager la largeur de la colonne. */
  laneCount: number
}

/**
 * Répartit en colonnes côte à côte les rendez-vous qui se superposent.
 *
 * Devenu nécessaire depuis qu'Arzu peut volontairement en superposer deux :
 * empilés au même endroit, ils se masqueraient l'un l'autre. Les rendez-vous
 * sont regroupés par grappes de superposition, et toute une grappe partage la
 * largeur, pour que les blocs restent alignés verticalement.
 */
export const assignTimelineLanes = (
  appointments: TimelineInterval[],
): TimelineLane[] => {
  const order = appointments
    .map((interval, index) => ({ interval, index }))
    .sort(
      (first, second) =>
        first.interval.startMinute - second.interval.startMinute ||
        first.index - second.index,
    )
  const lanes: TimelineLane[] = appointments.map(() => ({
    lane: 0,
    laneCount: 1,
  }))
  // Une grappe court tant qu'un rendez-vous commence avant la fin du plus
  // tardif de ceux qui précèdent.
  let cluster: Array<{ interval: TimelineInterval; index: number }> = []
  let clusterEnd = Number.NEGATIVE_INFINITY

  const flush = () => {
    const laneEnds: number[] = []
    for (const { interval, index } of cluster) {
      const lane = laneEnds.findIndex(end => end <= interval.startMinute)
      const assigned = lane === -1 ? laneEnds.length : lane
      laneEnds[assigned] = interval.endMinute
      ;(lanes[index] as TimelineLane).lane = assigned
    }
    for (const { index } of cluster)
      (lanes[index] as TimelineLane).laneCount = laneEnds.length
    cluster = []
    clusterEnd = Number.NEGATIVE_INFINITY
  }

  for (const entry of order) {
    if (cluster.length && entry.interval.startMinute >= clusterEnd) flush()
    cluster.push(entry)
    clusterEnd = Math.max(clusterEnd, entry.interval.endMinute)
  }
  if (cluster.length) flush()

  return lanes
}

/**
 * Le pas des départs proposés au survol de l'agenda.
 *
 * La demi-heure interdisait de caser un rendez-vous à 10:45 juste avant un
 * autre à 11:00 ; le quart d'heure est déjà le pas des heures saisies à la
 * main (`isAdminAppointmentTime`), les deux gestes s'accordent enfin.
 */
export const QUICK_ADD_STEP_MINUTES = 15

/** Le plancher tactile du projet, rappelé dans `components/ui/button.tsx`. */
export const MINIMUM_TOUCH_TARGET_PX = 44

/**
 * De combien étendre, en pixels, la zone cliquable d'une bande de
 * pré-remplissage au-dessus et en dessous de la bande dessinée.
 *
 * Un quart d'heure mesure 16,5 px sur la semaine et 22,5 px sur la journée :
 * donner 44 px à chacun des quarts d'heure d'une plage libre continue est
 * géométriquement impossible, la place n'existe pas. La cible s'étend donc dans
 * le vide qui entoure la bande — jamais sur la bande voisine, sans quoi l'heure
 * atteinte deviendrait imprévisible. Une plage isolée entre deux rendez-vous
 * atteint ainsi 44 px ; au milieu d'une longue plage libre, deux bandes
 * voisines mènent de toute façon au même écran, à un quart d'heure près.
 */
export const getQuickAddTouchPadding = (
  minute: number,
  freeStarts: readonly number[],
  bounds: { startMinute: number; endMinute: number },
  pixelsPerMinute: number,
): { top: number; bottom: number } => {
  const drawn = QUICK_ADD_STEP_MINUTES * pixelsPerMinute
  const missing = MINIMUM_TOUCH_TARGET_PX - drawn
  if (missing <= 0) return { top: 0, bottom: 0 }

  const free = new Set(freeStarts)
  const roomAbove = free.has(minute - QUICK_ADD_STEP_MINUTES)
    ? 0
    : Math.max(0, (minute - bounds.startMinute) * pixelsPerMinute)
  const roomBelow = free.has(minute + QUICK_ADD_STEP_MINUTES)
    ? 0
    : Math.max(
        0,
        (bounds.endMinute - minute - QUICK_ADD_STEP_MINUTES) * pixelsPerMinute,
      )

  const sides = (roomAbove > 0 ? 1 : 0) + (roomBelow > 0 ? 1 : 0)
  if (sides === 0) return { top: 0, bottom: 0 }

  const top = Math.min(missing / sides, roomAbove)
  return { top, bottom: Math.min(missing - top, roomBelow) }
}

export const getFreeTimelineStarts = (day: AdminTimelineDay): number[] => {
  const closures = day.exceptions.filter(
    exception => exception.type === 'UNAVAILABLE',
  )
  const occupied = day.appointments.filter(
    appointment => appointment.status === 'CONFIRMED',
  )
  const starts: number[] = []

  for (
    let minute = day.timelineStartMinute;
    minute + QUICK_ADD_STEP_MINUTES <= day.timelineEndMinute;
    minute += QUICK_ADD_STEP_MINUTES
  ) {
    const candidate = {
      startMinute: minute,
      endMinute: minute + QUICK_ADD_STEP_MINUTES,
    }
    const insideOpening = day.openings.some(
      opening =>
        candidate.startMinute >= opening.startMinute &&
        candidate.endMinute <= opening.endMinute,
    )
    if (!insideOpening) continue
    if (closures.some(closure => overlaps(closure, candidate))) continue
    if (occupied.some(interval => overlaps(interval, candidate))) continue
    starts.push(minute)
  }

  return starts
}

/** Les pauses et fermetures qui coupent la journée, pour la liste du jour. */
export const getTimelinePauses = (
  day: AdminTimelineDay,
): AdminTimelineException[] => {
  const first = Math.min(...day.openings.map(opening => opening.startMinute))
  const last = Math.max(...day.openings.map(opening => opening.endMinute))
  return day.exceptions
    .filter(
      exception =>
        exception.type === 'UNAVAILABLE' &&
        day.openings.some(opening => overlaps(opening, exception)),
    )
    .map(exception => ({
      ...exception,
      startMinute: Math.max(exception.startMinute, first),
      endMinute: Math.min(exception.endMinute, last),
    }))
}

/** Les quarts d'heure libres qui se suivent, réunis : « libre de 10:45 à 14:00 ». */
export const getFreeTimelineRuns = (
  day: AdminTimelineDay,
  /** Rien avant cette minute : le temps déjà passé n'est plus libre. */
  fromMinute = 0,
): TimelineInterval[] =>
  mergeMinuteIntervals(
    getFreeTimelineStarts(day)
      .filter(minute => minute >= fromMinute)
      .map(minute => ({
        startMinute: minute,
        endMinute: minute + QUICK_ADD_STEP_MINUTES,
      })),
  )

export const formatTimelineMinute = (minute: number): string =>
  `${Math.floor(minute / 60)
    .toString()
    .padStart(2, '0')}:${(minute % 60).toString().padStart(2, '0')}`

/** « 14:00 » + 60 → « 15:00 », sans passer minuit. */
export const addMinutesToTime = (time: string, minutes: number): string => {
  const [hour = 0, minute = 0] = time.split(':').map(Number)
  return formatTimelineMinute(
    Math.min(hour * 60 + minute + minutes, MINUTES_PER_DAY - 15),
  )
}

export const isAdminAppointmentTime = (value: string): boolean => {
  const match = /^(\d{2}):(\d{2})$/.exec(value)
  if (!match) return false
  const hour = Number(match[1])
  const minute = Number(match[2])
  return (
    hour >= 0 && hour <= 23 && minute >= 0 && minute <= 59 && minute % 15 === 0
  )
}
