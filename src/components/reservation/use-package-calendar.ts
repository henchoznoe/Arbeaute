import {
  useEffect,
  useEffectEvent,
  useRef,
  useState,
  useTransition,
} from 'react'
import { getPublicWeekAvailability } from '@/lib/actions/reservation'
import type { DayAvailability } from '@/lib/reservation/availability'
import {
  clampDateKey,
  formatCalendarPeriod,
} from '@/lib/reservation/calendar-view'
import { addLocalDays } from '@/lib/reservation/time'
import {
  hasCompleteWeek,
  mergeAvailability,
  weekDateKeys,
} from '@/lib/reservation/week-cache'

const firstFreeDay = (
  availability: Record<string, DayAvailability>,
  viewStart: string,
): string | undefined =>
  weekDateKeys(viewStart).find(
    dateKey => (availability[dateKey]?.slots.length ?? 0) > 0,
  )

/** Une séance de forfait ne se demande pas : seules les heures libres restent. */
const keepOpenSlots = (
  days: Record<string, DayAvailability>,
  maxDate: string,
): Record<string, DayAvailability> =>
  Object.fromEntries(
    Object.entries(days).map(([dateKey, day]) => {
      const slots =
        dateKey <= maxDate
          ? day.slots.filter(slot => slot.state === 'OPEN')
          : []
      const state =
        slots.length > 0
          ? 'AVAILABLE'
          : day.state === 'CLOSED'
            ? 'CLOSED'
            : 'FULL'
      return [dateKey, { state, slots }]
    }),
  )

/** Le calendrier des deux parcours forfait : l'achat et la séance suivante. */
export const usePackageCalendar = ({
  serviceId,
  minDate,
  maxDate,
  initialDate = minDate,
  initialStartsAt = '',
}: {
  serviceId: string
  minDate: string
  maxDate: string
  initialDate?: string
  initialStartsAt?: string
}) => {
  const [viewStart, setViewStart] = useState(initialDate)
  const [date, setDate] = useState(initialDate)
  const [startsAt, setStartsAt] = useState(initialStartsAt)
  const [availability, setAvailability] = useState<
    Record<string, DayAvailability>
  >({})
  const [loading, startLoading] = useTransition()
  const [failed, setFailed] = useState(false)
  const [slotGone, setSlotGone] = useState(false)
  const chooseSlot = (slot: string) => {
    setStartsAt(slot)
    setSlotGone(false)
  }
  // Avance quand une heure vient d'être prise, ou sur demande : la semaine est relue.
  const [revision, setRevision] = useState(0)
  const requestRef = useRef(0)
  const lastWeekStart = addLocalDays(maxDate, -6)
  const maxViewStart = lastWeekStart < minDate ? minDate : lastWeekStart

  // L'heure a pu changer pendant le chargement : c'est la dernière qui compte.
  const keepSlotIfFree = useEffectEvent(
    (loaded: Record<string, DayAvailability>) => {
      const free = Object.values(loaded).some(day =>
        day.slots.some(slot => slot.startsAt === startsAt),
      )
      if (free || !startsAt) return
      chooseSlot('')
      setSlotGone(true)
    },
  )

  // biome-ignore lint/correctness/useExhaustiveDependencies: `revision` force la relecture.
  useEffect(() => {
    const request = requestRef.current + 1
    requestRef.current = request
    if (!serviceId) return
    startLoading(async () => {
      const answer = await getPublicWeekAvailability(
        { services: serviceId },
        viewStart,
      )
      if (requestRef.current !== request) return
      setFailed(!answer)
      // Sans réponse, l'heure choisie reste : la réservation la revérifie.
      if (!answer) return
      const loaded = keepOpenSlots(answer.days, maxDate)
      setAvailability(current => mergeAvailability(current, loaded))
      keepSlotIfFree(loaded)
      setDate(current =>
        weekDateKeys(viewStart).includes(current) &&
        (loaded[current]?.slots.length ?? 0) > 0
          ? current
          : (firstFreeDay(loaded, viewStart) ?? viewStart),
      )
    })
  }, [maxDate, serviceId, viewStart, revision])

  /** Un autre soin a d'autres durées, donc d'autres heures. */
  const reset = () => {
    setAvailability({})
    setFailed(false)
    chooseSlot('')
    setRevision(current => current + 1)
  }

  return {
    startsAt,
    reset,
    pickerProps: {
      announcement: `Période du ${formatCalendarPeriod(viewStart, addLocalDays(viewStart, 6))} affichée.`,
      availability,
      date,
      loading,
      maxDate,
      minDate,
      onChangeWeek: (amount: number) => {
        const next = clampDateKey(
          addLocalDays(viewStart, amount),
          minDate,
          maxViewStart,
        )
        setViewStart(next)
        setDate(firstFreeDay(availability, next) ?? next)
        chooseSlot('')
      },
      onSelectDate: (dateKey: string) => {
        setDate(dateKey)
        chooseSlot('')
      },
      onSelectSlot: chooseSlot,
      onRetry: failed ? () => setRevision(current => current + 1) : undefined,
      slotGone,
      ready: hasCompleteWeek(availability, viewStart),
      startsAt,
      viewStart,
    },
  }
}
