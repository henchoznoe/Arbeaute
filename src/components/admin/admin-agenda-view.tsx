import { AlertTriangle, ChevronLeft, ChevronRight } from 'lucide-react'
import { useEffect, useState } from 'react'
import { AdminDayList } from '@/components/admin/admin-day-list'
import { AdminWeekGrid } from '@/components/admin/admin-week-grid'
import { AdminWeekLink } from '@/components/admin/admin-week-link'
import { MarkerLegend } from '@/components/admin/appointment-markers'
import { Button } from '@/components/ui/button'
import { Link } from '@/components/ui/link'
import type { AdminTimelineDay } from '@/lib/admin/agenda-timeline'
import { countVisits } from '@/lib/admin/dashboard-metrics'
import { ADMIN_AGENDA_DATE_EVENT } from '@/lib/admin/navigation'
import { formatCalendarPeriod } from '@/lib/reservation/calendar-view'
import { addLocalDays } from '@/lib/reservation/time'
import { cn } from '@/lib/utils/cn'
import { capitalizeFirst } from '@/lib/utils/format'

type MobileView = 'week' | 'day'

/** Le dernier choix d'Arzu sur ce téléphone : semaine en colonnes ou journée. */
const VIEW_KEY = 'arbeaute-agenda-vue'

export const AdminAgendaView = ({
  anchor,
  today,
  days,
  visibleDays,
}: Readonly<{
  anchor: string
  today: string
  days: AdminTimelineDay[]
  /** Jours de la semaine montrés en colonnes, réglés dans « Réglages ». */
  visibleDays: number[]
}>) => {
  const [selectedDate, setSelectedDate] = useState(anchor)
  const [view, setView] = useState<MobileView>(() =>
    localStorage.getItem(VIEW_KEY) === 'day' ? 'day' : 'week',
  )

  useEffect(() => setSelectedDate(anchor), [anchor])

  const chooseView = (next: MobileView) => {
    setView(next)
    localStorage.setItem(VIEW_KEY, next)
  }

  const selectDate = (dateKey: string) => {
    setSelectedDate(dateKey)
    const url = new URL(window.location.href)
    url.searchParams.set('date', dateKey)
    window.history.replaceState(window.history.state, '', url)
    window.dispatchEvent(
      new CustomEvent(ADMIN_AGENDA_DATE_EVENT, { detail: dateKey }),
    )
  }

  // Un réglage vide ne doit jamais laisser un agenda sans colonne.
  const chosenDays = days.filter(day => visibleDays.includes(day.dayOfWeek))
  const shownDays = chosenDays.length ? chosenDays : days
  const hiddenWithAppointments = days.filter(
    day => !shownDays.includes(day) && day.appointments.length,
  )
  const selectedDay = days.find(day => day.dateKey === selectedDate) ?? days[0]
  const firstDate = days[0].dateKey
  const thisWeek = days.some(day => day.isToday)

  return (
    <>
      <div className="flex flex-wrap items-center gap-x-4 gap-y-3 pb-4">
        <h1 className="mr-auto font-heading text-[1.625rem] leading-tight sm:text-title">
          {capitalizeFirst(
            formatCalendarPeriod(firstDate, days.at(-1)?.dateKey ?? firstDate),
          )}
        </h1>
        <div className="flex flex-wrap items-center gap-2 max-md:w-full">
          <AdminWeekLink
            href={`/admin?date=${addLocalDays(firstDate, -7)}`}
            label="Semaine précédente"
          >
            <ChevronLeft className="size-5" />
          </AdminWeekLink>
          <AdminWeekLink
            href={`/admin?date=${addLocalDays(firstDate, 7)}`}
            label="Semaine suivante"
          >
            <ChevronRight className="size-5" />
          </AdminWeekLink>
          {thisWeek ? null : (
            <Button asChild variant="outline">
              <Link href="/admin">Cette semaine</Link>
            </Button>
          )}
          <fieldset className="ml-auto flex rounded-lg bg-muted p-1 md:hidden">
            <legend className="sr-only">Affichage</legend>
            {(
              [
                ['week', 'Semaine'],
                ['day', 'Jour'],
              ] as const
            ).map(([key, label]) => (
              <button
                key={key}
                type="button"
                aria-pressed={view === key}
                onClick={() => chooseView(key)}
                className={cn(
                  'min-h-9 rounded-md px-3.5',
                  view === key
                    ? 'bg-card font-medium text-primary shadow-xs'
                    : 'text-muted-foreground',
                )}
              >
                {label}
              </button>
            ))}
          </fieldset>
        </div>
      </div>

      <section
        aria-label="La semaine en colonnes"
        className={cn(view === 'day' && 'max-md:hidden')}
      >
        <AdminWeekGrid
          days={shownDays}
          anchor={selectedDate}
          today={today}
          visible={view === 'week'}
          onOpenDay={dateKey => {
            selectDate(dateKey)
            chooseView('day')
          }}
        />
        <MarkerLegend days={shownDays} />
        {hiddenWithAppointments.length ? (
          <p className="mt-3 text-sm text-muted-foreground">
            {hiddenWithAppointments
              .map(
                day =>
                  `${capitalizeFirst(day.label)} : ${countVisits(day.appointments)} rendez-vous`,
              )
              .join(', ')}
            , sans colonne ici.{' '}
            <Link
              href="/admin/settings/agenda"
              className="font-medium text-primary underline underline-offset-4"
            >
              Afficher ces jours
            </Link>
          </p>
        ) : null}
        <p className="mt-3 text-sm text-muted-foreground">
          Touchez une heure libre pour ajouter un rendez-vous ou une pause, ou
          un rendez-vous pour l’ouvrir
        </p>
      </section>

      {view === 'day' ? (
        <section className="md:hidden">
          {/* Des boutons, pas des onglets : le motif ARIA promettrait une
              navigation aux flèches que cette rangée n'a pas. */}
          <fieldset className="-mx-1 grid grid-cols-7 gap-1">
            <legend className="sr-only">Choisir un jour de la semaine</legend>
            {days.map(day => {
              const isSelected = day.dateKey === selectedDay.dateKey
              const overlap = day.appointments.some(a => a.hasVisualOverlap)
              return (
                <button
                  key={day.dateKey}
                  type="button"
                  aria-pressed={isSelected}
                  aria-label={`${day.label}, ${countVisits(day.appointments)} rendez-vous${overlap ? ', dont deux en même temps' : ''}`}
                  onClick={() => selectDate(day.dateKey)}
                  className={cn(
                    'relative flex min-h-16 flex-col items-center justify-center gap-1 rounded-lg',
                    isSelected
                      ? 'bg-primary text-primary-foreground'
                      : day.isToday
                        ? 'bg-brand-soft text-primary'
                        : !day.openings.length && 'text-muted-foreground',
                  )}
                >
                  <span className="text-sm leading-none">{day.shortLabel}</span>
                  <span className="text-xl leading-none font-medium tabular-nums">
                    {day.dayNumber}
                  </span>
                  {overlap ? (
                    <AlertTriangle
                      aria-hidden="true"
                      className={cn(
                        'size-3.5',
                        !isSelected && 'text-destructive',
                      )}
                    />
                  ) : (
                    <span
                      aria-hidden="true"
                      className={cn(
                        'my-1 size-1.5 rounded-full bg-current',
                        !day.appointments.length && 'invisible',
                      )}
                    />
                  )}
                </button>
              )
            })}
          </fieldset>
          <h2 className="mt-6 mb-3 font-heading text-2xl">
            {selectedDay.isToday
              ? 'Aujourd’hui'
              : capitalizeFirst(selectedDay.label)}
          </h2>
          <AdminDayList day={selectedDay} today={today} />
        </section>
      ) : null}
      {days[days.length - 1].dateKey < today ? null : (
        <Link
          href={`/admin/journee?date=${selectedDay.dateKey}`}
          className="mt-3 inline-flex min-h-11 items-center font-medium text-primary underline decoration-primary/35 underline-offset-5 hover:decoration-primary"
        >
          Un empêchement ? Prévenir tout le monde d’un coup
        </Link>
      )}
    </>
  )
}
