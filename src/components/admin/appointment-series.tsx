import { useEffect, useState } from 'react'
import { CheckRow, Notice } from '@/components/admin/admin-page'
import { FormField, formControlClass } from '@/components/ui/form-field'
import type { AdminAppointmentSeriesPreview } from '@/lib/actions/admin-agenda'
import { formatCalendarDayTitle } from '@/lib/reservation/calendar-view'
import { cn } from '@/lib/utils/cn'
import { capitalizeFirst } from '@/lib/utils/format'

export interface SeriesRhythm {
  occurrenceCount: number
  intervalWeeks: number
}

const MAX_OCCURRENCES = 24
const INTERVALS = [1, 2, 3, 4, 6, 8, 12]

/**
 * Répéter le rendez-vous : le nombre, le rythme, et aussitôt la liste des
 * dates avec celles qui coincent. Rien n'est créé avant le bouton du bas.
 */
export const AppointmentSeries = ({
  rhythm,
  onChange,
  maxCount,
  loadPreview,
  preview,
  onPreview,
  acknowledged,
  onAcknowledge,
}: Readonly<{
  rhythm: SeriesRhythm
  onChange: (rhythm: SeriesRhythm) => void
  /** Les séances qu'il reste dans un forfait. */
  maxCount?: number
  loadPreview: (
    rhythm: SeriesRhythm,
  ) => Promise<{ message: string; preview?: AdminAppointmentSeriesPreview }>
  preview: AdminAppointmentSeriesPreview | null
  onPreview: (preview: AdminAppointmentSeriesPreview | null) => void
  acknowledged: boolean
  onAcknowledge: (acknowledged: boolean) => void
}>) => {
  const [error, setError] = useState<string | null>(null)
  const limit = Math.min(MAX_OCCURRENCES, maxCount ?? MAX_OCCURRENCES)

  // biome-ignore lint/correctness/useExhaustiveDependencies: les fonctions viennent du parcours et changent à chaque rendu ; seul le rythme relance le calcul.
  useEffect(() => {
    let current = true
    onPreview(null)
    setError(null)
    loadPreview(rhythm).then(result => {
      if (!current) return
      onPreview(result.preview ?? null)
      if (!result.preview) setError(result.message)
    })
    return () => {
      current = false
    }
  }, [rhythm.occurrenceCount, rhythm.intervalWeeks])

  return (
    <div className="pt-2 pb-5">
      <div className="grid grid-cols-2 gap-4">
        <FormField controlId="series-count" label="En tout">
          <select
            id="series-count"
            value={rhythm.occurrenceCount}
            onChange={event =>
              onChange({
                ...rhythm,
                occurrenceCount: Number(event.target.value),
              })
            }
            className={formControlClass}
          >
            {Array.from({ length: limit - 1 }, (_, index) => index + 2).map(
              count => (
                <option key={count} value={count}>
                  {count} rendez-vous
                </option>
              ),
            )}
          </select>
        </FormField>
        <FormField controlId="series-interval" label="Rythme">
          <select
            id="series-interval"
            value={rhythm.intervalWeeks}
            onChange={event =>
              onChange({ ...rhythm, intervalWeeks: Number(event.target.value) })
            }
            className={formControlClass}
          >
            {INTERVALS.map(weeks => (
              <option key={weeks} value={weeks}>
                {weeks === 1
                  ? 'Chaque semaine'
                  : `Toutes les ${weeks} semaines`}
              </option>
            ))}
          </select>
        </FormField>
      </div>

      {error ? (
        <Notice tone="danger" className="mt-5">
          {error}
        </Notice>
      ) : null}
      {preview ? (
        <>
          <ol className="mt-5 divide-y border-y">
            {preview.occurrences.map(occurrence => (
              <li
                key={occurrence.index}
                className="flex flex-wrap items-baseline justify-between gap-x-4 py-3"
              >
                <span>
                  {capitalizeFirst(
                    formatCalendarDayTitle(occurrence.date, true),
                  )}{' '}
                  à {occurrence.time}
                </span>
                <span
                  className={cn(
                    occurrence.conflictTime
                      ? 'font-medium text-destructive'
                      : occurrence.outsidePublicHours
                        ? 'font-medium text-warning-strong'
                        : 'text-muted-foreground',
                  )}
                >
                  {occurrence.conflictTime
                    ? `Déjà pris à ${occurrence.conflictTime}`
                    : occurrence.outsidePublicHours
                      ? 'Hors ouverture'
                      : 'Libre'}
                </span>
              </li>
            ))}
          </ol>
          {preview.conflictCount > 0 ? (
            <Notice tone="danger" className="mt-5">
              Toutes les dates doivent être libres. Changez le rythme, le nombre
              ou la première date.
            </Notice>
          ) : preview.outsidePublicHoursCount > 0 ? (
            <Notice tone="warning" className="mt-5 py-1">
              <CheckRow
                label="Garder aussi les dates hors ouverture"
                checked={acknowledged}
                onChange={event => onAcknowledge(event.target.checked)}
              />
            </Notice>
          ) : null}
        </>
      ) : error ? null : (
        <p className="mt-5 text-muted-foreground" role="status">
          Vérification des dates…
        </p>
      )}
    </div>
  )
}
