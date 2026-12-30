import { ChevronLeft, ChevronRight } from 'lucide-react'
import { useState, useTransition } from 'react'
import { useSearchParams } from 'react-router'
import {
  AvailabilityExceptionForm,
  type ExceptionIntent,
} from '@/components/admin/availability-exception-form'
import { ErrorNote } from '@/components/reservation/wizard-parts'
import { Button } from '@/components/ui/button'
import { ConfirmDialog } from '@/components/ui/confirm-dialog'
import { Link } from '@/components/ui/link'
import { SidePanel } from '@/components/ui/side-panel'
import { deleteAvailabilityExceptionGroup } from '@/lib/actions/admin-agenda'
import {
  type AvailabilityCalendarSegment,
  type AvailabilityExceptionGroup,
  countVisitsByDay,
  describeExceptionDay,
  hasAvailabilityExceptionOverlap,
  type UpcomingVisit,
} from '@/lib/admin/availability-calendar'
import { useRefresh } from '@/lib/api/refresh'
import {
  formatCalendarDayDate,
  formatCalendarDayTitle,
} from '@/lib/reservation/calendar-view'
import { formatLongDate } from '@/lib/reservation/time'
import { cn } from '@/lib/utils/cn'
import { capitalizeFirst } from '@/lib/utils/format'
import type { WeeklyRange } from './availability-week'

interface CalendarDay {
  dateKey: string
  dayNumber: string
  inMonth: boolean
  isToday: boolean
  segments: AvailabilityCalendarSegment[]
}

const WEEKDAY_LABELS = ['Lu', 'Ma', 'Me', 'Je', 'Ve', 'Sa', 'Di']

/** Le mot de la case : la couleur seule ne dirait rien à qui la distingue mal. */
const describeCell = (day: CalendarDay): string | null => {
  const closures = day.segments.filter(
    segment => segment.type === 'UNAVAILABLE',
  )
  if (closures.some(segment => segment.allDay)) return 'Fermé'
  if (closures.length) return 'En partie'
  return day.segments.length ? 'Ouvert' : null
}

const cellTones: Record<string, string> = {
  Fermé: 'border-transparent bg-foreground/85 text-background',
  'En partie': 'border-transparent bg-foreground/15',
  Ouvert: 'border-transparent bg-brand-soft',
}

export const AvailabilityExceptionCalendar = ({
  today,
  monthKey,
  monthLabel,
  previousMonth,
  nextMonth,
  days,
  segments,
  groups,
  weekly,
  upcoming,
}: Readonly<{
  today: string
  monthKey: string
  monthLabel: string
  previousMonth: string
  nextMonth: string
  days: CalendarDay[]
  segments: AvailabilityCalendarSegment[]
  groups: AvailabilityExceptionGroup[]
  weekly: WeeklyRange[]
  upcoming: UpcomingVisit[]
}>) => {
  const router = useRefresh()
  const [, setSearchParams] = useSearchParams()
  const [panel, setPanel] = useState<{
    date: string
    intent: ExceptionIntent
  } | null>(null)
  const [pending, startTransition] = useTransition()
  const [deleteError, setDeleteError] = useState<string | null>(null)
  const defaultDate = today.startsWith(monthKey) ? today : `${monthKey}-01`

  // Un refus s'affiche en tête de page, une réussite montre le mois concerné.
  const onSaved = (dateKey: string, error?: string) => {
    setPanel(null)
    setSearchParams(params => {
      if (error) params.set('error', error)
      else {
        params.delete('error')
        params.set('month', dateKey.slice(0, 7))
      }
      return params
    })
    router.refresh()
  }

  const removeGroup = (groupId: string) => {
    setDeleteError(null)
    startTransition(async () => {
      const result = await deleteAvailabilityExceptionGroup(groupId)
      if (result.ok) router.refresh()
      else setDeleteError(result.message)
    })
  }

  return (
    <>
      <div className="grid gap-2 sm:flex">
        <Button
          type="button"
          size="lg"
          onClick={() => setPanel({ date: defaultDate, intent: 'VACATION' })}
        >
          Noter des vacances
        </Button>
        <Button
          type="button"
          size="lg"
          variant="outline"
          onClick={() => setPanel({ date: defaultDate, intent: 'CLOSE' })}
        >
          Fermer ou ouvrir un jour
        </Button>
      </div>

      <div className="mt-6 flex items-center justify-between gap-3">
        <Button asChild variant="outline" size="icon">
          <Link
            href={`/admin/availability?month=${previousMonth}`}
            preventScrollReset
            aria-label="Mois précédent"
          >
            <ChevronLeft className="size-5" />
          </Link>
        </Button>
        <h3 className="text-lg font-medium">{capitalizeFirst(monthLabel)}</h3>
        <Button asChild variant="outline" size="icon">
          <Link
            href={`/admin/availability?month=${nextMonth}`}
            preventScrollReset
            aria-label="Mois suivant"
          >
            <ChevronRight className="size-5" />
          </Link>
        </Button>
      </div>

      <div
        className="mt-3 grid grid-cols-7 gap-1 text-center text-sm text-muted-foreground"
        aria-hidden="true"
      >
        {WEEKDAY_LABELS.map(day => (
          <span key={day} className="py-1">
            {day}
          </span>
        ))}
      </div>
      <div className="grid grid-cols-7 gap-1">
        {days.map(day => {
          const word = describeCell(day)
          return (
            <button
              key={day.dateKey}
              type="button"
              onClick={() => setPanel({ date: day.dateKey, intent: 'CLOSE' })}
              aria-label={describeExceptionDay(
                formatLongDate(new Date(`${day.dateKey}T12:00:00.000Z`)),
                day.segments.filter(segment => segment.type === 'AVAILABLE')
                  .length,
                day.segments.filter(segment => segment.type === 'UNAVAILABLE')
                  .length,
              )}
              className={cn(
                'flex min-h-14 min-w-0 flex-col items-center justify-center rounded-lg border tabular-nums transition-colors',
                word ? cellTones[word] : 'hover:bg-muted',
                day.inMonth ? '' : 'opacity-40',
                day.isToday ? 'ring-2 ring-primary' : '',
              )}
            >
              {day.dayNumber}
              {word ? (
                <span className="text-2xs leading-tight">{word}</span>
              ) : null}
            </button>
          )
        })}
      </div>

      {deleteError ? <ErrorNote>{deleteError}</ErrorNote> : null}
      {groups.length ? (
        <ul className="mt-6 divide-y border-y">
          {groups.map(group => {
            const period = `${formatCalendarDayDate(group.from)}${group.to === group.from ? '' : ` au ${formatCalendarDayDate(group.to)}`}`
            const own = segments.filter(
              segment => segment.groupId === group.groupId,
            )
            const closes = group.type === 'UNAVAILABLE'
            const busyDays = closes ? countVisitsByDay(own, upcoming) : []
            // « Prévenir une journée » vise tout le monde : pour quelques heures
            // fermées, l'agenda laisse choisir le bon rendez-vous.
            const allDay = own.every(segment => segment.allDay)
            const staysClosed = hasAvailabilityExceptionOverlap(
              own,
              segments.filter(
                segment =>
                  segment.type === 'UNAVAILABLE' &&
                  segment.groupId !== group.groupId,
              ),
            )
            return (
              <li
                key={group.groupId}
                className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 py-4"
              >
                <div>
                  <p className="text-lg leading-snug font-medium">
                    {group.label ||
                      (group.type === 'AVAILABLE'
                        ? 'Ouverture en plus'
                        : 'Fermeture')}
                  </p>
                  <p className="text-muted-foreground">
                    {capitalizeFirst(period)},{' '}
                    {group.timeLabels.join(' et ').toLowerCase()}
                  </p>
                  {busyDays.length ? (
                    <div className="mt-2">
                      <p className="font-medium">
                        {allDay
                          ? 'Des rendez-vous restent prévus. Prévenir :'
                          : 'Des rendez-vous restent prévus :'}
                      </p>
                      <ul>
                        {busyDays.map(({ dateKey, count }) => (
                          <li key={dateKey}>
                            <Link
                              href={`/admin${allDay ? '/journee' : ''}?date=${dateKey}`}
                              className="inline-flex min-h-11 items-center text-primary underline decoration-primary/35 underline-offset-5 hover:decoration-primary"
                            >
                              {capitalizeFirst(
                                formatCalendarDayTitle(dateKey, true),
                              )}
                              , {count} rendez-vous
                            </Link>
                          </li>
                        ))}
                      </ul>
                    </div>
                  ) : null}
                </div>
                <ConfirmDialog
                  title={
                    group.type === 'AVAILABLE'
                      ? 'Supprimer cette ouverture ?'
                      : 'Supprimer cette fermeture ?'
                  }
                  description={`Vos heures habituelles reprennent${group.dayCount > 1 ? `, du ${period}` : ` le ${period}`}${staysClosed ? ', sauf pendant vos autres fermetures' : ''}.`}
                  confirmLabel="Oui, supprimer"
                  cancelLabel="Non, garder"
                  onConfirm={() => removeGroup(group.groupId)}
                  pending={pending}
                  trigger={
                    <Button
                      type="button"
                      variant="destructive"
                      disabled={pending}
                    >
                      Supprimer
                    </Button>
                  }
                />
              </li>
            )
          })}
        </ul>
      ) : (
        <p className="mt-5 text-muted-foreground">
          Rien de particulier ce mois-ci
        </p>
      )}

      <SidePanel
        open={panel !== null}
        onOpenChange={open => !open && setPanel(null)}
        title={
          panel?.intent === 'VACATION' ? 'Vacances' : 'Fermer ou ouvrir un jour'
        }
      >
        {panel ? (
          <AvailabilityExceptionForm
            key={`${panel.date}-${panel.intent}`}
            initialDate={panel.date}
            initialIntent={panel.intent}
            segments={segments}
            weekly={weekly}
            upcoming={upcoming}
            onSaved={onSaved}
          />
        ) : null}
      </SidePanel>
    </>
  )
}
