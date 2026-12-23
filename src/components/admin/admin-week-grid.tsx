import { AlertTriangle, Plus } from 'lucide-react'
import { useEffect, useRef } from 'react'
import { useCurrentMinute } from '@/components/admin/use-current-minute'
import { Link } from '@/components/ui/link'
import {
  type AdminTimelineDay,
  assignTimelineLanes,
  formatTimelineMinute,
  getFreeTimelineStarts,
  getQuickAddTouchPadding,
  getWeekTimelineBounds,
  QUICK_ADD_STEP_MINUTES,
} from '@/lib/admin/agenda-timeline'
import { formatCalendarWeekday } from '@/lib/reservation/calendar-view'
import { cn } from '@/lib/utils/cn'
import { capitalizeFirst } from '@/lib/utils/format'

/**
 * La semaine en colonnes, à l'échelle des heures : un rendez-vous occupe sa
 * durée réelle et les trous se voient. C'est la vue préférée d'Arzu, sur
 * ordinateur comme sur téléphone, où les colonnes glissent de côté.
 */
const PIXELS_PER_MINUTE = 1.4

type Appointment = AdminTimelineDay['appointments'][number]

/** Ni ouverture ni rendez-vous : la colonne se resserre et laisse sa place. */
const isClosedDay = (day: AdminTimelineDay): boolean =>
  !day.appointments.length && !getFreeTimelineStarts(day).length

const appointmentTone = (appointment: Appointment, past: boolean): string => {
  if (appointment.hasVisualOverlap)
    return 'bg-[color-mix(in_oklab,var(--destructive)_10%,var(--card))] outline-2 -outline-offset-2 outline-destructive'
  if (appointment.status === 'NO_SHOW')
    return 'bg-card text-muted-foreground outline-1 -outline-offset-1 outline-dashed outline-input'
  return past
    ? 'bg-brand-subtle outline-1 -outline-offset-1 outline-brand-line/70'
    : 'bg-brand-soft hover:bg-brand-line'
}

const AppointmentBlock = ({
  appointment,
  next,
  past,
  top,
  left,
  width,
}: Readonly<{
  appointment: Appointment
  /** Le soin suivant de la même visite. */
  next?: Appointment
  past: boolean
  top: number
  left: number
  width: number
}>) => {
  const { visitLink } = appointment
  const height = Math.max(
    20,
    (appointment.endMinute - appointment.startMinute) * PIXELS_PER_MINUTE -
      (next ? 0 : 1),
  )
  const time = formatTimelineMinute(appointment.startMinute)
  const absent = appointment.status === 'NO_SHOW'
  return (
    <Link
      href={`/admin/appointments/${appointment.id}`}
      aria-label={`${time}, ${appointment.customerName}, ${appointment.serviceLabel}${absent ? ', absence' : ''}${appointment.hasVisualOverlap ? ', en même temps qu’un autre rendez-vous' : ''}${next ? `, suivi de ${next.serviceLabel} à ${formatTimelineMinute(next.startMinute)}` : ''}`}
      className={cn(
        // Un soin court ne montre que sa première ligne ; au survol et au
        // clavier, le bloc reprend sa hauteur et passe devant les suivants.
        'absolute z-20 h-(--block-height) overflow-hidden rounded-md px-2 text-sm leading-tight transition-colors hover:z-30 hover:h-auto hover:min-h-(--block-height) focus-visible:z-30 focus-visible:h-auto focus-visible:min-h-(--block-height)',
        height < 34 ? 'py-px' : height < 50 ? 'py-1' : 'py-1.5',
        appointmentTone(appointment, past),
        next && 'rounded-b-none',
        (visitLink === 'middle' || visitLink === 'end') &&
          'rounded-t-none border-t border-background',
      )}
      style={{
        top,
        left: `calc(${left}% + 2px)`,
        width: `calc(${width}% - 4px)`,
        ['--block-height' as string]: `${height}px`,
      }}
    >
      <span
        className={cn('block truncate font-medium', absent && 'line-through')}
      >
        {appointment.customerName}
      </span>
      <span className="block truncate text-xs leading-snug">
        <span className="tabular-nums">
          {time}–{formatTimelineMinute(appointment.endMinute)}
        </span>
        {absent ? ' · Absence' : ''}
      </span>
      <span className="block text-xs leading-snug text-muted-foreground">
        {appointment.serviceLabel}
      </span>
    </Link>
  )
}

export const AdminWeekGrid = ({
  days,
  anchor,
  today,
  visible,
  onOpenDay,
}: Readonly<{
  days: AdminTimelineDay[]
  anchor: string
  today: string
  /** Masquée, la grille n'a pas de largeur : elle se place en réapparaissant. */
  visible: boolean
  /** Sur téléphone, toucher un jour ouvre sa liste. */
  onOpenDay: (dateKey: string) => void
}>) => {
  const scrollerRef = useRef<HTMLDivElement>(null)
  const currentMinute = useCurrentMinute()
  const openDays = days.filter(day => !isClosedDay(day))
  const bounds = getWeekTimelineBounds(openDays.length ? openDays : days)
  const height = (bounds.endMinute - bounds.startMinute) * PIXELS_PER_MINUTE + 1
  const offset = (minute: number) =>
    (minute - bounds.startMinute) * PIXELS_PER_MINUTE
  const hours = Array.from(
    { length: Math.floor((bounds.endMinute - bounds.startMinute) / 60) + 1 },
    (_, index) => bounds.startMinute + index * 60,
  )

  // Les colonnes débordent sur téléphone : on ouvre sur le jour choisi.
  useEffect(() => {
    const scroller = scrollerRef.current
    const column = scroller?.querySelector<HTMLElement>(
      `[data-day="${anchor}"]`,
    )
    if (visible && scroller && column)
      scroller.scrollLeft = column.offsetLeft - scroller.offsetLeft - 48
  }, [anchor, visible])

  return (
    <div
      ref={scrollerRef}
      className="isolate -mx-4 overflow-auto overscroll-x-contain border-y max-md:max-h-[calc(100dvh-13.5rem)] sm:-mx-8 md:mx-0 md:overflow-visible md:border-t-0"
    >
      <div className="flex min-w-max md:min-w-0">
        <div className="sticky left-0 z-50 w-12 shrink-0 bg-background">
          <div className="sticky top-0 z-10 h-16 border-b bg-background md:top-16" />
          <div className="relative" style={{ height }}>
            {hours.map(minute => (
              <span
                key={minute}
                className={cn(
                  'absolute right-2 text-xs text-muted-foreground tabular-nums',
                  minute === bounds.startMinute
                    ? 'translate-y-0.5'
                    : '-translate-y-1/2',
                  minute === bounds.endMinute && 'hidden',
                )}
                style={{ top: offset(minute) }}
              >
                {formatTimelineMinute(minute)}
              </span>
            ))}
          </div>
        </div>

        <div
          className="flex min-w-0 flex-1 md:grid md:[grid-template-columns:var(--columns)]"
          style={{
            ['--columns' as string]: days
              .map(day =>
                isClosedDay(day) ? 'minmax(0, 0.45fr)' : 'minmax(0, 1fr)',
              )
              .join(' '),
          }}
        >
          {days.map(day => {
            const closed = isClosedDay(day)
            const past = day.dateKey < today
            const freeStarts = getFreeTimelineStarts(day)
            const lanes = assignTimelineLanes(
              day.appointments.map(appointment => ({
                startMinute: appointment.occupiedStartMinute,
                endMinute: appointment.occupiedEndMinute,
              })),
            )
            const closures = day.exceptions.filter(
              exception => exception.type === 'UNAVAILABLE',
            )
            return (
              <section
                key={day.dateKey}
                data-day={day.dateKey}
                aria-label={capitalizeFirst(day.label)}
                className={cn(
                  'relative min-w-0 border-l',
                  closed ? 'w-16 md:w-auto' : 'w-31 md:w-auto',
                )}
              >
                <div className="sticky top-0 z-40 flex h-16 items-center justify-between gap-1 border-b bg-background pl-2 md:top-16">
                  <button
                    type="button"
                    onClick={() => onOpenDay(day.dateKey)}
                    className="flex h-full min-w-0 flex-1 flex-col justify-center text-left md:pointer-events-none"
                  >
                    <span
                      className={cn(
                        'text-sm leading-none',
                        day.isToday
                          ? 'font-medium text-primary'
                          : 'text-muted-foreground',
                      )}
                    >
                      {day.isToday && !closed
                        ? 'Aujourd’hui'
                        : capitalizeFirst(formatCalendarWeekday(day.dateKey))}
                    </span>
                    <span
                      className={cn(
                        'mt-1 font-heading text-2xl leading-none',
                        day.isToday && 'text-primary',
                        closed && 'text-muted-foreground',
                      )}
                    >
                      {day.dayNumber}
                    </span>
                  </button>
                  {day.appointments.some(a => a.hasVisualOverlap) ? (
                    <AlertTriangle
                      className="mr-2 size-5 shrink-0 text-destructive"
                      aria-label="Deux rendez-vous en même temps"
                    />
                  ) : null}
                  {closed ? null : (
                    <Link
                      href={`/admin/appointments/new?date=${day.dateKey}`}
                      aria-label={`Ajouter un rendez-vous le ${day.label}`}
                      className="hidden size-11 shrink-0 place-items-center rounded-lg text-muted-foreground transition-colors hover:bg-brand-soft hover:text-primary lg:grid"
                    >
                      <Plus className="size-5" />
                    </Link>
                  )}
                </div>

                <div className="relative bg-muted" style={{ height }}>
                  {closed ? (
                    <p className="px-2 pt-3 text-sm leading-snug text-muted-foreground">
                      Fermé
                      {closures[0]?.label ? (
                        <span className="block wrap-anywhere">
                          {closures[0].label}
                        </span>
                      ) : null}
                    </p>
                  ) : null}

                  {day.openings.map(opening => (
                    <div
                      key={opening.startMinute}
                      className="absolute inset-x-0 bg-card"
                      style={{
                        top: offset(opening.startMinute),
                        height:
                          (opening.endMinute - opening.startMinute) *
                          PIXELS_PER_MINUTE,
                      }}
                    />
                  ))}

                  {closed
                    ? null
                    : closures.map(closure => {
                        const start = Math.max(
                          closure.startMinute,
                          bounds.startMinute,
                        )
                        const end = Math.min(
                          closure.endMinute,
                          bounds.endMinute,
                        )
                        return start < end ? (
                          <div
                            key={closure.id}
                            className="absolute inset-x-0 z-10 overflow-hidden bg-muted px-2 py-1.5 text-sm leading-snug text-muted-foreground"
                            style={{
                              top: offset(start),
                              height: (end - start) * PIXELS_PER_MINUTE,
                            }}
                          >
                            Fermé
                            {closure.label ? ` · ${closure.label}` : ''}
                          </div>
                        ) : null
                      })}

                  {hours.map(minute => (
                    <div
                      key={minute}
                      className="pointer-events-none absolute inset-x-0 border-t"
                      style={{ top: offset(minute) }}
                    />
                  ))}

                  {/* Toucher un blanc pré-remplit l'heure. Hors du parcours au
                      clavier : « + » en tête de colonne y mène sans cent
                      cinquante arrêts. */}
                  {freeStarts.map(minute => {
                    const touch = getQuickAddTouchPadding(
                      minute,
                      freeStarts,
                      bounds,
                      PIXELS_PER_MINUTE,
                    )
                    const time = formatTimelineMinute(minute)
                    return (
                      <Link
                        key={minute}
                        href={`/admin/appointments/new?date=${day.dateKey}&time=${time}`}
                        tabIndex={-1}
                        aria-label={`Ajouter un rendez-vous le ${day.label} à ${time}`}
                        className="group absolute inset-x-0.5 z-10 block"
                        style={{
                          top: offset(minute) - touch.top,
                          paddingTop: touch.top,
                          paddingBottom: touch.bottom,
                        }}
                      >
                        <span
                          className="flex items-center gap-1 rounded-md px-2 text-xs leading-none font-medium text-primary tabular-nums opacity-0 group-hover:bg-brand-soft group-hover:opacity-100"
                          style={{
                            height: QUICK_ADD_STEP_MINUTES * PIXELS_PER_MINUTE,
                          }}
                        >
                          <Plus className="size-3.5" /> {time}
                        </span>
                      </Link>
                    )
                  })}

                  {day.appointments.map((appointment, index) => {
                    const lane = lanes[index] ?? { lane: 0, laneCount: 1 }
                    const width = 100 / lane.laneCount
                    const next = day.appointments.find(
                      item => item.id === appointment.nextInVisitId,
                    )
                    const left = lane.lane * width
                    const hasMargins =
                      appointment.occupiedStartMinute <
                        appointment.startMinute ||
                      appointment.occupiedEndMinute > appointment.endMinute
                    return (
                      <div key={appointment.id}>
                        {/* Installation et rangement : occupé, mais pas le soin. */}
                        {hasMargins && appointment.status !== 'NO_SHOW' ? (
                          <div
                            className="pointer-events-none absolute z-10 rounded-md bg-brand-soft/45"
                            style={{
                              top: offset(appointment.occupiedStartMinute),
                              height:
                                (appointment.occupiedEndMinute -
                                  appointment.occupiedStartMinute) *
                                PIXELS_PER_MINUTE,
                              left: `calc(${left}% + 2px)`,
                              width: `calc(${width}% - 4px)`,
                            }}
                          />
                        ) : null}
                        <AppointmentBlock
                          appointment={appointment}
                          next={next}
                          past={
                            past ||
                            (day.isToday &&
                              appointment.endMinute <= currentMinute)
                          }
                          top={offset(appointment.startMinute)}
                          left={left}
                          width={width}
                        />
                        {/* Le fil relie les soins d'une visite, trou compris. */}
                        {appointment.visitLink === 'none' ? null : (
                          <div
                            aria-hidden="true"
                            className="pointer-events-none absolute z-30 w-[3px] bg-primary"
                            style={{
                              top: offset(appointment.startMinute),
                              height:
                                ((next?.startMinute ?? appointment.endMinute) -
                                  appointment.startMinute) *
                                PIXELS_PER_MINUTE,
                              left: `calc(${left}% + 2px)`,
                            }}
                          />
                        )}
                      </div>
                    )
                  })}

                  {/* Le fil de l'heure, la signature de la maison. */}
                  {day.isToday &&
                  currentMinute > bounds.startMinute &&
                  currentMinute < bounds.endMinute ? (
                    <div
                      aria-hidden="true"
                      className="pointer-events-none absolute inset-x-0 z-30 h-0.5 bg-primary"
                      style={{ top: offset(currentMinute) - 1 }}
                    >
                      <span className="absolute -top-1 -left-1.5 size-2.5 rounded-full bg-primary" />
                    </div>
                  ) : null}
                </div>
              </section>
            )
          })}
        </div>
      </div>
    </div>
  )
}
