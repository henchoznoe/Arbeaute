import { ChevronLeft, ChevronRight } from 'lucide-react'
import { useLoaderData } from 'react-router'
import {
  AdminPage,
  AdminPageHeader,
  AdminSection,
  rowListClass,
} from '@/components/admin/admin-page'
import { AdminWeekLink } from '@/components/admin/admin-week-link'
import { FilterLinks } from '@/components/admin/filter-links'
import { Link } from '@/components/ui/link'
import {
  bookedShare,
  describeChange,
  findQuietHours,
  hasEnoughHours,
  isYearPeriod,
  shiftPeriod,
  skipEmptyStart,
} from '@/lib/admin/report'
import { formatCalendarMonth } from '@/lib/reservation/calendar-view'
import {
  capitalizeFirst,
  enumerate,
  formatCount,
  formatDuration,
  formatPrice,
} from '@/lib/utils/format'
import type { ReportResponse } from '@/pages/admin/report'

const WEEKDAYS = [
  'dimanche',
  'lundi',
  'mardi',
  'mercredi',
  'jeudi',
  'vendredi',
  'samedi',
]

const reportHref = (period: string): string => `/admin/bilan?period=${period}`

const periodLabel = (period: string): string =>
  isYearPeriod(period) ? period : formatCalendarMonth(period)

/** « déc. 2026 », pour tenir à côté d'une barre sur un téléphone. */
const shortMonth = (month: string): string =>
  new Intl.DateTimeFormat('fr-CH', {
    timeZone: 'UTC',
    month: 'short',
    year: 'numeric',
  }).format(new Date(`${month}-01T12:00:00.000Z`))

/** Douze mois au plus, une barre et son montant : rien à survoler sur un téléphone. */
const MonthBars = ({ data }: Readonly<{ data: ReportResponse }>) => {
  const highest = Math.max(
    1,
    ...data.months.map(month => month.revenueCents + month.plannedCents),
  )
  const months = skipEmptyStart(data.months)
  const hasPlanned = data.months.some(month => month.plannedCents > 0)
  return (
    <>
      {hasPlanned ? (
        <p className="mb-4 flex flex-wrap gap-x-5 gap-y-1 text-sm">
          <span className="inline-flex items-center gap-2">
            <span aria-hidden="true" className="size-3 rounded-xs bg-primary" />
            Déjà fait
          </span>
          <span className="inline-flex items-center gap-2">
            <span
              aria-hidden="true"
              className="size-3 rounded-xs border border-primary bg-brand-soft"
            />
            Encore prévu
          </span>
        </p>
      ) : null}
      <ol>
        {months.map(({ month, revenueCents, plannedCents }) => (
          <li key={month}>
            <Link
              href={reportHref(month)}
              aria-current={month === data.period ? 'page' : undefined}
              className="group grid min-h-11 grid-cols-[5.5rem_minmax(0,1fr)] items-center gap-3 rounded-lg aria-[current=page]:font-medium sm:grid-cols-[7rem_minmax(0,1fr)]"
            >
              <span className="decoration-primary/50 underline-offset-4 group-hover:underline">
                {capitalizeFirst(shortMonth(month))}
              </span>
              <span className="flex min-w-0 items-center gap-0.5">
                {revenueCents > 0 ? (
                  <span
                    aria-hidden="true"
                    className="h-4 min-w-1 rounded-r-sm bg-primary"
                    style={{ width: `${(revenueCents / highest) * 65}%` }}
                  />
                ) : null}
                {plannedCents > 0 ? (
                  <span
                    aria-hidden="true"
                    className="h-4 min-w-1 rounded-r-sm border border-primary bg-brand-soft"
                    style={{ width: `${(plannedCents / highest) * 65}%` }}
                  />
                ) : null}
                <span className="pl-2 text-sm whitespace-nowrap tabular-nums">
                  {formatPrice(revenueCents + plannedCents)}
                  {plannedCents > 0 ? (
                    <span className="sr-only">
                      , dont {formatPrice(plannedCents)} encore prévus
                    </span>
                  ) : null}
                </span>
              </span>
            </Link>
          </li>
        ))}
      </ol>
    </>
  )
}

const QuietHours = ({
  hours,
}: Readonly<{ hours: ReportResponse['hours'] }>) => {
  const days = [1, 2, 3, 4, 5, 6, 0].filter(day =>
    hours.some(cell => cell.dayOfWeek === day),
  )
  const rows = [...new Set(hours.map(cell => cell.hour))].sort((a, b) => a - b)
  const quiet = findQuietHours(hours)
  return (
    <>
      <p className="text-lg leading-relaxed">
        {quiet.length
          ? `Les plus calmes : ${enumerate(quiet.map(cell => `le ${WEEKDAYS[cell.dayOfWeek]} à ${cell.hour} h`))}.`
          : hasEnoughHours(hours)
            ? 'Aucune heure n’est restée vraiment calme.'
            : 'Encore trop peu de jours pour dire quelles heures sont calmes.'}
      </p>
      <div className="-mx-4 mt-4 overflow-x-auto px-4 sm:mx-0 sm:px-0">
        <table className="w-full border-separate border-spacing-0.5 text-center tabular-nums">
          <caption className="sr-only">
            Part des heures ouvertes qui étaient prises, par jour et par heure
          </caption>
          <thead>
            <tr>
              <td />
              {days.map(day => (
                <th
                  key={day}
                  scope="col"
                  className="px-1 pb-1 text-sm font-medium"
                >
                  {capitalizeFirst(WEEKDAYS[day].slice(0, 3))}
                  <span className="sr-only">{WEEKDAYS[day].slice(3)}</span>
                </th>
              ))}
            </tr>
          </thead>
          <tbody>
            {rows.map(hour => (
              <tr key={hour}>
                <th
                  scope="row"
                  className="w-12 pr-2 text-right text-sm font-normal whitespace-nowrap text-muted-foreground"
                >
                  {hour} h
                </th>
                {days.map(day => {
                  const cell = hours.find(
                    item => item.dayOfWeek === day && item.hour === hour,
                  )
                  return cell ? (
                    <td
                      key={day}
                      className="h-10 min-w-12 rounded-sm text-sm"
                      style={{
                        backgroundColor: `color-mix(in oklab, var(--primary) ${Math.round(bookedShare(cell) * 0.4)}%, var(--muted))`,
                      }}
                    >
                      {bookedShare(cell)} %
                    </td>
                  ) : (
                    <td key={day} className="text-sm text-muted-foreground">
                      <span className="sr-only">Fermé</span>
                    </td>
                  )
                })}
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </>
  )
}

const ReportScreen = () => {
  const data = useLoaderData<ReportResponse>()
  const { period, totals, previous, thisMonth } = data
  const isYear = isYearPeriod(period)
  const next = shiftPeriod(period, 1)
  const previousPeriod = shiftPeriod(period, -1)
  const previousLabel = periodLabel(previousPeriod)
  // Au-delà du mois en cours, il n'y a que du prévu : l'agenda le montre mieux.
  const hasNext = next <= (isYear ? thisMonth.slice(0, 4) : thisMonth)
  const returning = totals.people - totals.newPeople
  const figures = [
    {
      label: 'Montant réalisé',
      value: formatPrice(totals.revenueCents),
      help: describeChange(
        totals.revenueCents,
        previous?.revenueCents,
        previousLabel,
      ),
    },
    {
      label: 'Visites',
      value: formatCount(totals.visits),
      help: describeChange(totals.visits, previous?.visits, previousLabel),
    },
    {
      label: 'Temps de soin',
      value: formatDuration(totals.workedMinutes),
      help: describeChange(
        totals.workedMinutes,
        previous?.workedMinutes,
        previousLabel,
      ),
    },
    { label: 'Absences notées', value: formatCount(totals.absences) },
  ]
  const bestServices = data.services.slice(0, 10)
  const otherServices = data.services.length - bestServices.length

  return (
    <AdminPage>
      <AdminPageHeader
        backHref="/admin/settings"
        backLabel="Réglages"
        title="Bilan"
      />
      <FilterLinks
        label="Période"
        options={{ month: 'Un mois', year: 'Une année' }}
        current={isYear ? 'year' : 'month'}
        href={key =>
          reportHref(
            key === 'year'
              ? period.slice(0, 4)
              : isYear
                ? period === thisMonth.slice(0, 4)
                  ? thisMonth
                  : `${period}-12`
                : period,
          )
        }
      />
      <div className="mt-6 flex items-center gap-2">
        <h2 className="mr-auto font-heading text-2xl">
          {capitalizeFirst(periodLabel(period))}
        </h2>
        <AdminWeekLink
          href={reportHref(previousPeriod)}
          label={capitalizeFirst(previousLabel)}
        >
          <ChevronLeft className="size-5" />
        </AdminWeekLink>
        {hasNext ? (
          <AdminWeekLink
            href={reportHref(next)}
            label={capitalizeFirst(periodLabel(next))}
          >
            <ChevronRight className="size-5" />
          </AdminWeekLink>
        ) : null}
      </div>

      <dl className="mt-5 grid grid-cols-2 gap-x-6 gap-y-7">
        {figures.map(figure => (
          <div key={figure.label} className="flex flex-col-reverse justify-end">
            {figure.help ? (
              <dd className="mt-1 text-sm leading-snug text-muted-foreground">
                {figure.help}
              </dd>
            ) : null}
            <dd className="mt-1 text-2xl font-medium tabular-nums">
              {figure.value}
            </dd>
            <dt className="text-muted-foreground">{figure.label}</dt>
          </div>
        ))}
      </dl>
      {totals.plannedVisits > 0 ? (
        <p className="mt-6 leading-relaxed">
          Encore prévu : {formatCount(totals.plannedVisits)} rendez-vous, pour{' '}
          {formatPrice(totals.plannedCents)}
        </p>
      ) : null}
      <p className="mt-2 text-sm leading-relaxed text-muted-foreground">
        Les montants viennent du prix de chaque rendez-vous, pas de ce qui a été
        encaissé. Les bons Realdeals comptent pour zéro.
      </p>

      {skipEmptyStart(data.months).length ? (
        <AdminSection title="Mois par mois">
          <MonthBars data={data} />
        </AdminSection>
      ) : null}

      {totals.people > 0 ? (
        <AdminSection title="Les personnes venues">
          <p className="text-lg leading-relaxed">
            {totals.people === 1
              ? 'Une personne est venue'
              : `${formatCount(totals.people)} personnes sont venues`}
            {' : '}
            {returning === 0
              ? 'toutes pour la première fois'
              : `${formatCount(returning)} déjà connue${returning > 1 ? 's' : ''} et ${formatCount(totals.newPeople)} nouvelle${totals.newPeople > 1 ? 's' : ''}`}
          </p>
          <Link
            href="/admin/recontacter"
            className="mt-1 inline-flex min-h-11 items-center font-medium text-primary underline decoration-primary/35 underline-offset-5 hover:decoration-primary"
          >
            Voir qui n’est pas revenu
          </Link>
        </AdminSection>
      ) : null}

      {bestServices.length ? (
        <AdminSection title="Les soins qui rapportent le plus">
          <ol className={rowListClass}>
            {bestServices.map(service => (
              <li
                key={service.label}
                className="flex items-baseline justify-between gap-4 py-3"
              >
                <span className="min-w-0">
                  <span className="block font-medium wrap-anywhere">
                    {service.label}
                  </span>
                  <span className="text-sm text-muted-foreground">
                    {formatCount(service.count)} fois
                  </span>
                </span>
                <span className="shrink-0 font-medium tabular-nums">
                  {formatPrice(service.revenueCents)}
                </span>
              </li>
            ))}
          </ol>
          {otherServices > 0 ? (
            <p className="mt-3 text-muted-foreground">
              {otherServices === 1
                ? 'Un autre soin a rapporté moins'
                : `${otherServices} autres soins ont rapporté moins`}
            </p>
          ) : null}
        </AdminSection>
      ) : null}

      {data.hours.length ? (
        <AdminSection
          title="Les heures calmes"
          description="La part de vos heures d’ouverture qui était prise, jusqu’à hier, d’après votre horaire actuel"
        >
          <QuietHours hours={data.hours} />
        </AdminSection>
      ) : null}
    </AdminPage>
  )
}

export default ReportScreen
