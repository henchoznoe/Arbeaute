import { ChevronLeft, ChevronRight } from 'lucide-react'
import { AdminWeekLink } from '@/components/admin/admin-week-link'
import { FilterLinks } from '@/components/admin/filter-links'
import { isYearPeriod, periodLabel, shiftPeriod } from '@/lib/admin/report'
import { capitalizeFirst } from '@/lib/utils/format'

/** Un mois ou une année, et ses voisins : le même choix pour chaque relevé. */
export const PeriodNav = ({
  period,
  thisMonth,
  href,
}: Readonly<{
  period: string
  thisMonth: string
  href: (period: string) => string
}>) => {
  const isYear = isYearPeriod(period)
  const previous = shiftPeriod(period, -1)
  const next = shiftPeriod(period, 1)
  // Au-delà du mois en cours, il n'y a que du prévu : l'agenda le montre mieux.
  const hasNext = next <= (isYear ? thisMonth.slice(0, 4) : thisMonth)
  const sameMonth = isYear
    ? period === thisMonth.slice(0, 4)
      ? thisMonth
      : `${period}-12`
    : period
  return (
    <>
      <FilterLinks
        label="Période"
        options={{ month: 'Un mois', year: 'Une année' }}
        current={isYear ? 'year' : 'month'}
        href={key => href(key === 'year' ? period.slice(0, 4) : sameMonth)}
      />
      <div className="mt-6 flex items-center gap-2">
        <h2 className="mr-auto font-heading text-2xl">
          {capitalizeFirst(periodLabel(period))}
        </h2>
        <AdminWeekLink
          href={href(previous)}
          label={capitalizeFirst(periodLabel(previous))}
        >
          <ChevronLeft className="size-5" />
        </AdminWeekLink>
        {hasNext ? (
          <AdminWeekLink
            href={href(next)}
            label={capitalizeFirst(periodLabel(next))}
          >
            <ChevronRight className="size-5" />
          </AdminWeekLink>
        ) : null}
      </div>
    </>
  )
}
