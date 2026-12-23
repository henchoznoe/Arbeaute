import type {
  AppointmentStatus,
  AvailabilityExceptionType,
} from '@/lib/admin/types'
import { getAppointmentRevenueCents } from '@/lib/packages/domain'
import {
  getLocalDayBounds,
  getLocalDayOfWeek,
  localDateMinuteToUtc,
} from '@/lib/reservation/time'

interface Interval {
  start: Date
  end: Date
}

interface DashboardAppointment {
  visitId?: string | null
  startsAt: Date
  occupiedStartsAt: Date
  occupiedEndsAt: Date
  serviceDurationMinutes: number
  servicePriceCents: number
  hasRealdeals?: boolean
  status: AppointmentStatus
  recognisedPackage?: { packagePriceCents: number } | null
  packageSession?: unknown | null
}

interface DashboardWeeklyRange {
  dayOfWeek: number
  startMinute: number
  endMinute: number
}

interface DashboardException {
  type: AvailabilityExceptionType
  startsAt: Date
  endsAt: Date
}

export interface DashboardMetrics {
  appointmentCount: number
  bookedMinutes: number
  plannedRevenueCents: number
  occupancyRate: number | null
  noShowCount: number
}

const mergeIntervals = (intervals: Interval[]): Interval[] => {
  const sorted = intervals
    .filter(interval => interval.start < interval.end)
    .sort((first, second) => first.start.getTime() - second.start.getTime())
  const merged: Interval[] = []
  for (const interval of sorted) {
    const previous = merged.at(-1)
    if (!previous || interval.start > previous.end) merged.push({ ...interval })
    else if (interval.end > previous.end) previous.end = interval.end
  }
  return merged
}

const subtractIntervals = (
  openings: Interval[],
  closures: Interval[],
): Interval[] => {
  let remaining = mergeIntervals(openings)
  for (const closure of mergeIntervals(closures)) {
    remaining = remaining.flatMap(opening => {
      if (closure.end <= opening.start || closure.start >= opening.end)
        return [opening]
      const pieces: Interval[] = []
      if (closure.start > opening.start)
        pieces.push({ start: opening.start, end: closure.start })
      if (closure.end < opening.end)
        pieces.push({ start: closure.end, end: opening.end })
      return pieces
    })
  }
  return remaining
}

const clippedInterval = (
  interval: Interval,
  bounds: Interval,
): Interval | null => {
  const start = interval.start < bounds.start ? bounds.start : interval.start
  const end = interval.end > bounds.end ? bounds.end : interval.end
  return start < end ? { start, end } : null
}

/** Les soins d'une même visite comptent pour un rendez-vous. */
export const countVisits = (
  appointments: { visitId?: string | null }[],
): number =>
  new Set(appointments.map(appointment => appointment.visitId ?? appointment))
    .size

const sumMinutes = (intervals: Interval[]): number =>
  Math.round(
    mergeIntervals(intervals).reduce(
      (total, interval) =>
        total + interval.end.getTime() - interval.start.getTime(),
      0,
    ) / 60_000,
  )

export const buildDashboardMetrics = ({
  dateKeys,
  appointments,
  weekly,
  exceptions,
}: {
  dateKeys: string[]
  appointments: DashboardAppointment[]
  weekly: DashboardWeeklyRange[]
  exceptions: DashboardException[]
}): DashboardMetrics => {
  const firstDateKey = dateKeys[0]
  const lastDateKey = dateKeys.at(-1)
  if (!firstDateKey || !lastDateKey)
    return {
      appointmentCount: 0,
      bookedMinutes: 0,
      plannedRevenueCents: 0,
      occupancyRate: null,
      noShowCount: 0,
    }
  const weekBounds = {
    start: getLocalDayBounds(firstDateKey).start,
    end: getLocalDayBounds(lastDateKey).end,
  }
  const openIntervals = dateKeys.flatMap(dateKey => {
    const dayBounds = getLocalDayBounds(dateKey)
    const exceptionsToday = exceptions.filter(
      exception =>
        exception.startsAt < dayBounds.end &&
        exception.endsAt > dayBounds.start,
    )
    const openings = [
      ...weekly
        .filter(range => range.dayOfWeek === getLocalDayOfWeek(dateKey))
        .map(range => ({
          start: localDateMinuteToUtc(dateKey, range.startMinute),
          end: localDateMinuteToUtc(dateKey, range.endMinute),
        })),
      ...exceptionsToday
        .filter(exception => exception.type === 'AVAILABLE')
        .map(exception =>
          clippedInterval(
            { start: exception.startsAt, end: exception.endsAt },
            dayBounds,
          ),
        )
        .filter((interval): interval is Interval => Boolean(interval)),
    ]
    const closures = exceptionsToday
      .filter(exception => exception.type === 'UNAVAILABLE')
      .map(exception =>
        clippedInterval(
          { start: exception.startsAt, end: exception.endsAt },
          dayBounds,
        ),
      )
      .filter((interval): interval is Interval => Boolean(interval))
    return subtractIntervals(openings, closures)
  })
  const occupiedIntervals = appointments
    .map(appointment =>
      clippedInterval(
        {
          start: appointment.occupiedStartsAt,
          end: appointment.occupiedEndsAt,
        },
        weekBounds,
      ),
    )
    .filter((interval): interval is Interval => Boolean(interval))
  const openMinutes = sumMinutes(openIntervals)
  const occupiedMinutes = sumMinutes(occupiedIntervals)

  return {
    appointmentCount: countVisits(
      appointments.filter(appointment => appointment.status !== 'NO_SHOW'),
    ),
    bookedMinutes: appointments.reduce(
      (total, appointment) => total + appointment.serviceDurationMinutes,
      0,
    ),
    plannedRevenueCents: appointments
      .filter(
        appointment =>
          appointment.status === 'CONFIRMED' ||
          appointment.status === 'COMPLETED',
      )
      .reduce(
        (total, appointment) => total + getAppointmentRevenueCents(appointment),
        0,
      ),
    occupancyRate:
      openMinutes > 0
        ? Math.min(100, Math.round((occupiedMinutes / openMinutes) * 100))
        : null,
    noShowCount: countVisits(
      appointments.filter(appointment => appointment.status === 'NO_SHOW'),
    ),
  }
}
