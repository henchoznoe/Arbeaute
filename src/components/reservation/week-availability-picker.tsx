import { ChevronLeft, ChevronRight } from 'lucide-react'
import { ErrorNote } from '@/components/reservation/wizard-parts'
import { Button } from '@/components/ui/button'
import { Skeleton, skeletonKeys } from '@/components/ui/skeleton'
import { track } from '@/lib/analytics'
import { contact } from '@/lib/constants/contact'
import type { DayAvailability } from '@/lib/reservation/availability'
import {
  availabilityShortStateLabels,
  availabilityStateLabels,
  formatCalendarDate,
  formatCalendarDayNumber,
  formatCalendarDayTitle,
  formatCalendarPeriod,
  formatCalendarWeekday,
  splitSlotsByHalfDay,
} from '@/lib/reservation/calendar-view'
import { addLocalDays } from '@/lib/reservation/time'
import { cn } from '@/lib/utils/cn'
import { capitalizeFirst } from '@/lib/utils/format'

interface WeekAvailabilityPickerProps {
  announcement: string
  availability: Record<string, DayAvailability>
  date: string
  loading: boolean
  maxDate: string
  minDate: string
  onChangeWeek: (amount: number) => void
  /** Absent là où la recherche du prochain jour libre n'existe pas. */
  onFindNext?: () => void
  findingNext?: boolean
  /** Le titre des heures qui touchent un autre rendez-vous. */
  suggestedTitle?: string
  onSelectDate: (dateKey: string) => void
  onSelectSlot: (startsAt: string) => void
  /** L'heure choisie a été prise entre-temps. */
  slotGone?: boolean
  /** Donné quand la semaine n'a pas pu être lue. */
  onRetry?: () => void
  ready: boolean
  startsAt: string
  viewStart: string
}

/** Assez d'heures pour que la zone garde à peu près sa taille habituelle. */
const slotSkeletonKeys = skeletonKeys(8)

const SlotGroup = ({
  title,
  slots,
  startsAt,
  onSelectSlot,
}: Readonly<{
  title: string
  slots: DayAvailability['slots']
  startsAt: string
  onSelectSlot: (startsAt: string) => void
}>) =>
  slots.length > 0 ? (
    <fieldset className="mt-5 min-w-0">
      <legend className="text-muted-foreground">{title}</legend>
      <div className="mt-2 grid grid-cols-4 gap-2 sm:grid-cols-6">
        {slots.map(slot => {
          const selected = startsAt === slot.startsAt
          return (
            <button
              key={slot.startsAt}
              type="button"
              onClick={() => onSelectSlot(slot.startsAt)}
              aria-pressed={selected}
              aria-label={
                slot.state === 'ON_REQUEST'
                  ? `${slot.label}, sur demande`
                  : undefined
              }
              className={cn(
                'min-h-12 rounded-lg border border-input bg-card font-medium tabular-nums transition-colors',
                selected
                  ? 'border-primary bg-primary text-primary-foreground'
                  : 'hover:border-primary',
                slot.state === 'ON_REQUEST' && !selected && 'border-dashed',
              )}
            >
              {slot.label}
            </button>
          )
        })}
      </div>
    </fieldset>
  ) : null

export const WeekAvailabilityPicker = ({
  announcement,
  availability,
  date,
  loading,
  maxDate,
  minDate,
  onChangeWeek,
  onFindNext,
  findingNext = false,
  suggestedTitle = 'Heures conseillées',
  onSelectDate,
  onSelectSlot,
  onRetry,
  slotGone = false,
  ready,
  startsAt,
  viewStart,
}: Readonly<WeekAvailabilityPickerProps>) => {
  // Sans réaction immédiate des flèches, le réflexe est de recliquer.
  const busy = loading || !ready
  const weekDates = Array.from({ length: 7 }, (_, index) =>
    addLocalDays(viewStart, index),
  )
  const lastCompleteWeekStart = addLocalDays(maxDate, -6)
  const maxViewStart =
    lastCompleteWeekStart < minDate ? minDate : lastCompleteWeekStart
  const slots = availability[date]?.slots ?? []
  // Une même journée peut porter les deux natures d'heures : une heure sur
  // demande ne doit jamais passer pour une heure qui se réserve.
  const openSlots = slots.filter(slot => slot.state === 'OPEN')
  // Une fois chacune : en tête, ou à sa place dans la journée.
  const suggested = openSlots.filter(slot => slot.suggested)
  const open = splitSlotsByHalfDay(openSlots.filter(slot => !slot.suggested))
  const requestSlots = slots.filter(slot => slot.state === 'ON_REQUEST')
  const weekHasSlots = weekDates.some(
    dateKey => (availability[dateKey]?.slots.length ?? 0) > 0,
  )

  return (
    <>
      <p className="sr-only" role="status" aria-live="polite">
        {announcement}
      </p>
      {slotGone ? (
        <p role="status" className="mb-4 text-lg leading-relaxed">
          L’heure que vous aviez choisie n’est plus libre. Choisissez-en une
          autre.
        </p>
      ) : null}
      {onRetry && !ready ? (
        <div className="mb-6">
          <ErrorNote>
            Les heures libres ne se chargent pas. Vérifiez votre connexion
            internet, puis réessayez.
          </ErrorNote>
          <Button
            type="button"
            variant="outline"
            aria-disabled={loading}
            onClick={() => {
              if (!loading) onRetry()
            }}
          >
            {loading ? 'Un instant…' : 'Réessayer'}
          </Button>
        </div>
      ) : null}
      <div className="flex items-center justify-between gap-2">
        <Button
          type="button"
          variant="outline"
          size="icon"
          onClick={() => {
            track('calendrier_semaine', { sens: 'avant' })
            onChangeWeek(-7)
          }}
          disabled={busy || viewStart <= minDate}
          aria-busy={busy}
          aria-label="Semaine précédente"
        >
          <ChevronLeft className="size-5" />
        </Button>
        <p className="text-center font-medium">
          {formatCalendarPeriod(viewStart, addLocalDays(viewStart, 6))}
        </p>
        <Button
          type="button"
          variant="outline"
          size="icon"
          onClick={() => {
            track('calendrier_semaine', { sens: 'apres' })
            onChangeWeek(7)
          }}
          disabled={busy || viewStart >= maxViewStart}
          aria-busy={busy}
          aria-label="Semaine suivante"
        >
          <ChevronRight className="size-5" />
        </Button>
      </div>

      <div className="mt-3 grid grid-cols-7 gap-1 sm:gap-2">
        {weekDates.map(dateKey => {
          const state = ready
            ? (availability[dateKey]?.state ?? 'CLOSED')
            : null
          const free = state === 'AVAILABLE' || state === 'ON_REQUEST'
          const selected = date === dateKey && free
          return (
            <button
              key={dateKey}
              type="button"
              onClick={() => onSelectDate(dateKey)}
              disabled={!free}
              aria-pressed={selected}
              aria-label={`${formatCalendarDate(dateKey)}${
                state ? `, ${availabilityStateLabels[state].toLowerCase()}` : ''
              }`}
              className={cn(
                'flex min-h-20 min-w-0 flex-col items-center justify-center gap-1 rounded-lg border border-transparent transition-colors',
                free
                  ? 'border-input bg-card hover:border-primary'
                  : 'text-muted-foreground',
                selected && 'border-primary bg-primary text-primary-foreground',
              )}
            >
              <span className="text-sm leading-none">
                {formatCalendarWeekday(dateKey)}
              </span>
              <span
                className={cn(
                  'text-xl leading-none tabular-nums',
                  free && 'font-medium',
                )}
              >
                {formatCalendarDayNumber(dateKey)}
              </span>
              {/* Une perle : pleine, on réserve ; vide, on demande. Un jour
                  sans heure n'en porte pas. */}
              <span
                aria-hidden="true"
                className={cn(
                  'size-2 rounded-full border-[1.5px] border-current',
                  state === 'AVAILABLE' && 'bg-current',
                  !free && 'invisible',
                )}
              />
              {state ? (
                <span className="hidden text-xs leading-none sm:inline">
                  {availabilityShortStateLabels[state]}
                </span>
              ) : null}
            </button>
          )
        })}
      </div>

      {busy ? (
        <div
          aria-hidden="true"
          className="mt-7 grid grid-cols-4 gap-2 sm:grid-cols-6"
        >
          {slotSkeletonKeys.map(key => (
            <Skeleton key={key} className="h-12 rounded-lg" />
          ))}
        </div>
      ) : slots.length > 0 ? (
        <>
          <p className="mt-7 font-medium">
            {capitalizeFirst(formatCalendarDayTitle(date, true))}
          </p>
          <SlotGroup
            title={suggestedTitle}
            slots={suggested}
            startsAt={startsAt}
            onSelectSlot={onSelectSlot}
          />
          <SlotGroup
            title="Matin"
            slots={open.morning}
            startsAt={startsAt}
            onSelectSlot={onSelectSlot}
          />
          <SlotGroup
            title="Après-midi"
            slots={open.afternoon}
            startsAt={startsAt}
            onSelectSlot={onSelectSlot}
          />
          {requestSlots.length > 0 ? (
            <div className="mt-6 rounded-xl bg-brand-subtle p-4 pt-1 sm:p-5 sm:pt-1">
              <SlotGroup
                title="Sur demande"
                slots={requestSlots}
                startsAt={startsAt}
                onSelectSlot={onSelectSlot}
              />
              <p className="mt-3 leading-relaxed">
                Arzu doit d’abord accepter cette heure. C’est urgent ? Appelez
                le{' '}
                <a
                  href={`tel:${contact.phoneRaw}`}
                  data-attr="appeler-reservation"
                  className="font-medium whitespace-nowrap underline underline-offset-4"
                >
                  {contact.phone}
                </a>
                .
              </p>
            </div>
          ) : null}
        </>
      ) : weekHasSlots ? null : (
        <p className="mt-7 text-lg">Rien de libre ces sept jours</p>
      )}

      {onFindNext && !busy ? (
        <button
          type="button"
          onClick={onFindNext}
          disabled={findingNext}
          className="mt-4 inline-flex min-h-11 items-center font-medium text-primary underline decoration-primary/35 underline-offset-5 hover:decoration-primary disabled:opacity-60"
        >
          {findingNext ? 'Recherche…' : 'Aller à la prochaine heure libre'}
        </button>
      ) : null}
    </>
  )
}
