import { formatCalendarMonth } from '@/lib/reservation/calendar-view'
import type { ReportResponse } from '@/pages/admin/report'

/** Une période du bilan : « 2026-12 » pour un mois, « 2026 » pour une année. */
export const isYearPeriod = (period: string): boolean => period.length === 4

export const shiftPeriod = (period: string, amount: number): string => {
  if (isYearPeriod(period)) return String(Number(period) + amount)
  const index =
    Number(period.slice(0, 4)) * 12 + Number(period.slice(5)) - 1 + amount
  return `${Math.floor(index / 12)}-${String((index % 12) + 1).padStart(2, '0')}`
}

export const periodLabel = (period: string): string =>
  isYearPeriod(period) ? period : formatCalendarMonth(period)

/** « 12 % de plus qu’en août 2026 » ; rien sans point de comparaison. */
export const describeChange = (
  current: number,
  previous: number | undefined,
  previousLabel: string,
): string | undefined => {
  if (!previous) return undefined
  const change = Math.round(((current - previous) / previous) * 100)
  return change === 0
    ? `Comme en ${previousLabel}`
    : `${Math.abs(change)} % de ${change > 0 ? 'plus' : 'moins'} qu’en ${previousLabel}`
}

type HourCell = ReportResponse['hours'][number]

/** Part du temps ouvert qui était prise, de 0 à 100. */
export const bookedShare = ({
  openMinutes,
  bookedMinutes,
}: Pick<HourCell, 'openMinutes' | 'bookedMinutes'>): number =>
  Math.round((bookedMinutes / openMinutes) * 100)

/** Sous deux heures d'ouverture, une case ne dit rien d'une habitude. */
const MEANINGFUL_MINUTES = 120

export const hasEnoughHours = (hours: HourCell[]): boolean =>
  hours.some(cell => cell.openMinutes >= MEANINGFUL_MINUTES)

/** Les mois d'avant le premier rendez-vous connu n'apprennent rien. */
export const skipEmptyStart = <
  Month extends { revenueCents: number; plannedCents: number },
>(
  months: Month[],
): Month[] => {
  const first = months.findIndex(
    month => month.revenueCents + month.plannedCents > 0,
  )
  return first === -1 ? [] : months.slice(first)
}

/** Les heures à remplir d'abord : les moins prises, trois au plus. */
export const findQuietHours = (hours: HourCell[]): HourCell[] =>
  hours
    .filter(cell => hasEnoughHours([cell]) && bookedShare(cell) < 50)
    .sort((first, second) => bookedShare(first) - bookedShare(second))
    .slice(0, 3)
