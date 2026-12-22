import { ChevronDown, X } from 'lucide-react'
import { FormField, formControlClass } from '@/components/ui/form-field'
import { SubmitButton } from '@/components/ui/submit-button'

export interface WeeklyRange {
  id: string
  dayOfWeek: number
  startMinute: number
  endMinute: number
}

const days = [
  { value: 1, label: 'Lundi' },
  { value: 2, label: 'Mardi' },
  { value: 3, label: 'Mercredi' },
  { value: 4, label: 'Jeudi' },
  { value: 5, label: 'Vendredi' },
  { value: 6, label: 'Samedi' },
  { value: 0, label: 'Dimanche' },
]

const minuteLabel = (minute: number): string =>
  `${String(Math.floor(minute / 60)).padStart(2, '0')}:${String(minute % 60).padStart(2, '0')}`

const formatRange = (
  range: Pick<WeeklyRange, 'startMinute' | 'endMinute'>,
): string => `${minuteLabel(range.startMinute)}–${minuteLabel(range.endMinute)}`

export const formatRanges = (
  ranges: Pick<WeeklyRange, 'startMinute' | 'endMinute'>[],
): string => ranges.map(formatRange).join(', ')

/** Les heures de chaque jour, lisibles d'un coup d'œil, modifiables sur place. */
export const AvailabilityWeek = ({
  weekly,
  onAdd,
  onRemove,
}: Readonly<{
  weekly: WeeklyRange[]
  onAdd: (formData: FormData) => Promise<void>
  onRemove: (id: string) => Promise<void>
}>) => (
  <div className="divide-y border-y">
    {days.map(day => {
      const ranges = weekly.filter(range => range.dayOfWeek === day.value)
      const name = day.label.toLowerCase()
      return (
        <details key={day.value} className="group">
          <summary className="flex min-h-16 cursor-pointer list-none items-center gap-3 py-2 [&::-webkit-details-marker]:hidden">
            <span className="w-24 shrink-0 text-lg font-medium">
              {day.label}
            </span>
            <span
              className={`flex-1 tabular-nums ${ranges.length ? '' : 'text-muted-foreground'}`}
            >
              {ranges.length ? formatRanges(ranges) : 'Fermé'}
            </span>
            <ChevronDown
              className="size-5 shrink-0 text-muted-foreground transition-transform group-open:rotate-180"
              aria-hidden="true"
            />
          </summary>
          <div className="pt-1 pb-6">
            {ranges.length ? (
              <ul className="flex flex-wrap gap-2">
                {ranges.map(range => (
                  <li key={range.id}>
                    <form
                      action={() => onRemove(range.id)}
                      className="flex items-center rounded-lg bg-brand-soft pl-4 tabular-nums"
                    >
                      {formatRange(range)}
                      <SubmitButton
                        aria-label={`Retirer ${formatRange(range)} le ${name}`}
                        variant="ghost"
                        size="icon"
                      >
                        <X className="size-5" />
                      </SubmitButton>
                    </form>
                  </li>
                ))}
              </ul>
            ) : null}
            <form
              action={onAdd}
              className="mt-4 grid grid-cols-2 items-end gap-3 sm:grid-cols-[1fr_1fr_auto]"
            >
              <input type="hidden" name="dayOfWeek" value={day.value} />
              <FormField controlId={`weekly-start-${day.value}`} label="De">
                <input
                  id={`weekly-start-${day.value}`}
                  name="startTime"
                  type="time"
                  step={900}
                  defaultValue={ranges.length ? '13:00' : '08:00'}
                  required
                  className={formControlClass}
                />
              </FormField>
              <FormField controlId={`weekly-end-${day.value}`} label="À">
                <input
                  id={`weekly-end-${day.value}`}
                  name="endTime"
                  type="time"
                  step={900}
                  defaultValue={ranges.length ? '18:00' : '12:00'}
                  required
                  className={formControlClass}
                />
              </FormField>
              <SubmitButton
                variant="outline"
                size="lg"
                pendingLabel="Un instant…"
                className="col-span-2 sm:col-span-1"
              >
                Ajouter ces heures
              </SubmitButton>
            </form>
          </div>
        </details>
      )
    })}
  </div>
)
