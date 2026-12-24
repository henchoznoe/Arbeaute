import { Phone, Plus } from 'lucide-react'
import { MarkerBadges } from '@/components/admin/appointment-markers'
import { useCurrentMinute } from '@/components/admin/use-current-minute'
import { Button } from '@/components/ui/button'
import { EmptyState } from '@/components/ui/empty-state'
import { Link } from '@/components/ui/link'
import {
  type AdminTimelineDay,
  formatTimelineMinute,
  getFreeTimelineRuns,
  getFreeTimelineStarts,
  getTimelinePauses,
} from '@/lib/admin/agenda-timeline'
import { formatAppointmentCountdown } from '@/lib/admin/next-appointment'
import { cn } from '@/lib/utils/cn'

/** Le fil plein qui relie les soins d'une même visite. */
const VisitThread = ({ className }: Readonly<{ className: string }>) => (
  <span
    className={cn('absolute left-1/2 border-l-2 border-primary', className)}
  />
)

/**
 * La journée en une liste, pour le téléphone entre deux soins : qui vient, à
 * quelle heure, et ce qui reste libre. Une ligne ouvre le rendez-vous, le
 * bouton appelle.
 */
export const AdminDayList = ({
  day,
  today,
}: Readonly<{ day: AdminTimelineDay; today: string }>) => {
  const currentMinute = useCurrentMinute()
  const isPast = day.dateKey < today
  const free = isPast
    ? []
    : getFreeTimelineRuns(day, day.isToday ? currentMinute : 0)
  const addHref = `/admin/appointments/new?date=${day.dateKey}`

  if (!day.appointments.length && !free.length) {
    const closed = !getFreeTimelineStarts(day).length
    const reason = day.exceptions.find(
      exception => exception.type === 'UNAVAILABLE' && exception.label,
    )?.label
    return (
      <EmptyState
        title={closed ? 'L’institut est fermé' : 'Aucun rendez-vous'}
        description={(closed && reason) || undefined}
        action={
          isPast ? null : (
            <Button asChild variant="outline">
              <Link href={addHref}>
                <Plus className="size-4" /> Ajouter quand même
              </Link>
            </Button>
          )
        }
      />
    )
  }

  const next = day.isToday
    ? day.appointments.find(
        appointment =>
          appointment.status === 'CONFIRMED' &&
          appointment.startMinute >= currentMinute,
      )
    : undefined
  const rows = [
    ...day.appointments.map(appointment => ({
      kind: 'appointment' as const,
      startMinute: appointment.startMinute,
      appointment,
    })),
    ...free.map(run => ({
      kind: 'free' as const,
      startMinute: run.startMinute,
      endMinute: run.endMinute,
    })),
    ...getTimelinePauses(day).map(pause => ({
      kind: 'pause' as const,
      startMinute: pause.startMinute,
      pause,
    })),
  ].sort((first, second) => first.startMinute - second.startMinute)

  const nextInVisit = (appointment: (typeof day.appointments)[number]) =>
    day.appointments.find(item => item.id === appointment.nextInVisitId)

  return (
    <ol>
      {rows.map((row, index) => {
        const time = formatTimelineMinute(row.startMinute)
        // Entre deux soins d'une visite, le fil continue par-dessus le trou.
        const insideVisit = day.appointments.some(appointment => {
          const following = nextInVisit(appointment)
          return (
            following &&
            appointment.startMinute < row.startMinute &&
            row.startMinute < following.startMinute
          )
        })
        if (row.kind === 'free')
          return (
            <li key={`free-${time}`} className="flex gap-3">
              <span className="w-12 shrink-0 pt-3.5 text-muted-foreground tabular-nums">
                {time}
              </span>
              <span
                aria-hidden="true"
                className="relative w-3 shrink-0 before:absolute before:inset-y-0 before:left-1/2 before:border-l before:border-dashed before:border-brand-line"
              >
                {insideVisit ? <VisitThread className="inset-y-0" /> : null}
              </span>
              <Link
                href={`${addHref}&time=${time}`}
                className="my-1 flex min-h-12 flex-1 items-center justify-between gap-3 rounded-lg px-3 text-muted-foreground transition-colors hover:bg-brand-subtle"
              >
                Libre jusqu’à {formatTimelineMinute(row.endMinute)}
                <span className="inline-flex items-center gap-1 font-medium text-primary">
                  <Plus className="size-4" aria-hidden="true" /> Ajouter
                </span>
              </Link>
            </li>
          )

        if (row.kind === 'pause')
          return (
            <li key={row.pause.id} className="flex gap-3">
              <span className="w-12 shrink-0 pt-3.5 text-muted-foreground tabular-nums">
                {time}
              </span>
              <span aria-hidden="true" className="relative w-3 shrink-0">
                {insideVisit ? <VisitThread className="inset-y-0" /> : null}
              </span>
              <Link
                href={`/admin/availability?month=${day.dateKey.slice(0, 7)}`}
                className="my-1 flex min-h-12 min-w-0 flex-1 items-center rounded-lg bg-muted px-3 text-muted-foreground"
              >
                <span className="min-w-0 wrap-anywhere">
                  {row.pause.label ?? 'Fermé'}, jusqu’à{' '}
                  {formatTimelineMinute(row.pause.endMinute)}
                </span>
              </Link>
            </li>
          )

        const { appointment } = row
        const following = nextInVisit(appointment)
        const before = rows[index - 1]
        const after = rows[index + 1]
        const joinsNext =
          after?.kind === 'appointment' && after.appointment === following
        const joinsPrevious =
          before?.kind === 'appointment' &&
          before.appointment.nextInVisitId === appointment.id
        const absent = appointment.status === 'NO_SHOW'
        const past =
          isPast || (day.isToday && appointment.endMinute <= currentMinute)
        return (
          <li key={appointment.id} className="flex gap-3">
            <span className="w-12 shrink-0 pt-4 text-lg leading-none font-medium tabular-nums">
              {time}
            </span>
            <span
              aria-hidden="true"
              className="relative w-3 shrink-0 before:absolute before:inset-y-0 before:left-1/2 before:border-l-2 before:border-brand-line"
            >
              {insideVisit || appointment.visitLink !== 'none' ? (
                <VisitThread
                  className={
                    appointment.visitLink === 'start'
                      ? 'top-5 bottom-0'
                      : appointment.visitLink === 'end'
                        ? 'top-0 h-5'
                        : 'inset-y-0'
                  }
                />
              ) : null}
              <span
                className={cn(
                  'absolute top-4 left-1/2 size-3 -translate-x-[calc(50%-1px)] rounded-full border-2 border-primary',
                  past ? 'bg-primary' : 'bg-background',
                )}
              />
            </span>
            <div
              className={cn(
                'my-1 flex min-w-0 flex-1 items-start gap-1 rounded-lg',
                appointment.hasVisualOverlap
                  ? 'bg-destructive/10'
                  : absent
                    ? 'bg-muted'
                    : past
                      ? 'bg-brand-subtle'
                      : 'bg-brand-soft',
                joinsNext && 'mb-0 rounded-b-none',
                joinsPrevious &&
                  'mt-0 rounded-t-none border-t border-background',
              )}
            >
              <Link
                href={`/admin/appointments/${appointment.id}`}
                className="min-w-0 flex-1 py-2.5 pl-3"
              >
                <span
                  className={cn(
                    'block text-lg leading-snug font-medium',
                    absent && 'line-through',
                  )}
                >
                  {appointment.customerName}
                </span>
                <span className="mt-0.5 block leading-snug text-muted-foreground">
                  {appointment.serviceLabel}, jusqu’à{' '}
                  {formatTimelineMinute(appointment.endMinute)}
                </span>
                {following ? (
                  <span className="sr-only">
                    Suivi de {following.serviceLabel} à{' '}
                    {formatTimelineMinute(following.startMinute)}
                  </span>
                ) : null}
                <MarkerBadges
                  tinted
                  markers={appointment.markers}
                  className="mt-1.5"
                />
                {appointment === next ? (
                  <span className="mt-1 block font-medium text-primary">
                    {formatAppointmentCountdown(
                      appointment.startsAt,
                      new Date(),
                    )}
                  </span>
                ) : null}
                {absent ? (
                  <span className="mt-1 block font-medium">Absence</span>
                ) : null}
                {appointment.conflicts.map(conflict => {
                  const other = day.appointments.find(
                    item => item.id === conflict.appointmentId,
                  )
                  return other ? (
                    <span
                      key={other.id}
                      className="mt-1 block font-medium text-destructive"
                    >
                      En même temps que {other.customerName}
                    </span>
                  ) : null
                })}
              </Link>
              {appointment.customerPhone ? (
                <a
                  href={`tel:${appointment.customerPhone.replace(/\s/g, '')}`}
                  aria-label={`Appeler ${appointment.customerName}`}
                  className="grid size-12 shrink-0 place-items-center rounded-lg text-primary"
                >
                  <Phone className="size-5" />
                </a>
              ) : null}
            </div>
          </li>
        )
      })}
    </ol>
  )
}
