import { type FormEvent, useState, useTransition } from 'react'
import { Notice } from '@/components/admin/admin-page'
import { ErrorNote } from '@/components/reservation/wizard-parts'
import { Button } from '@/components/ui/button'
import { FormField, formControlClass } from '@/components/ui/form-field'
import { createAvailabilityException } from '@/lib/actions/admin-agenda'
import {
  type AvailabilityCalendarSegment,
  countVisitsByDay,
  hasAvailabilityExceptionOverlap,
  isAlreadyClosed,
  type UpcomingVisit,
} from '@/lib/admin/availability-calendar'
import { addLocalDays } from '@/lib/reservation/time'
import { cn } from '@/lib/utils/cn'
import type { WeeklyRange } from './availability-week'
import { formatRanges } from './availability-week'

type Shortcut = 'CUSTOM' | 'ALL_DAY' | 'COPY_WEEKLY' | 'VACATION'
export type ExceptionIntent = 'CLOSE' | 'OPEN' | 'VACATION'

const MAX_DAYS = 180
const WEEKDAYS = [
  'Dimanche',
  'Lundi',
  'Mardi',
  'Mercredi',
  'Jeudi',
  'Vendredi',
  'Samedi',
]

const weekdayOf = (dateKey: string): number =>
  new Date(`${dateKey}T12:00:00.000Z`).getUTCDay()

const dateKeysInRange = (from: string, to: string): string[] => {
  const keys: string[] = []
  for (
    let cursor = from;
    cursor <= to && keys.length <= MAX_DAYS;
    cursor = addLocalDays(cursor, 1)
  )
    keys.push(cursor)
  return keys
}

const minuteFromTime = (time: string): number => {
  const [hour, minute] = time.split(':').map(Number)
  return hour * 60 + minute
}

const submitLabels: Record<ExceptionIntent, string> = {
  VACATION: 'Ajouter les vacances',
  OPEN: 'Ajouter cette ouverture',
  CLOSE: 'Ajouter cette fermeture',
}

/** Des choix qui s'excluent, tous visibles : jamais une liste à dérouler. */
const Choices = <Value extends string>({
  legend,
  value,
  options,
  onChange,
}: Readonly<{
  legend: string
  value: Value
  options: readonly (readonly [Value, string])[]
  onChange: (value: Value) => void
}>) => (
  <fieldset>
    <legend className="mb-2 font-medium">{legend}</legend>
    <div className="grid gap-2">
      {options.map(([option, label]) => (
        <button
          key={option}
          type="button"
          aria-pressed={value === option}
          onClick={() => onChange(option)}
          className={cn(
            'min-h-12 rounded-lg border px-4 py-2 text-left font-medium transition-colors',
            value === option
              ? 'border-primary bg-brand-soft'
              : 'border-input bg-card hover:bg-muted',
          )}
        >
          {label}
        </button>
      ))}
    </div>
  </fieldset>
)

/** Fermer, ouvrir en plus ou partir en vacances, à partir d'une date. */
export const AvailabilityExceptionForm = ({
  initialDate,
  initialIntent,
  segments,
  weekly,
  upcoming,
  onSaved,
}: Readonly<{
  initialDate: string
  initialIntent: ExceptionIntent
  segments: AvailabilityCalendarSegment[]
  weekly: WeeklyRange[]
  upcoming: UpcomingVisit[]
  onSaved: (dateKey: string, error?: string) => void
}>) => {
  const [pending, startTransition] = useTransition()
  const [from, setFrom] = useState(initialDate)
  // Un jour particulier a toujours une fin, même quand elle tombe le jour
  // même : une case vide laissait croire à une période sans terme.
  const [to, setTo] = useState(
    initialIntent === 'VACATION' ? addLocalDays(initialDate, 6) : initialDate,
  )
  const [intent, setIntent] = useState<ExceptionIntent>(initialIntent)
  const [shortcut, setShortcut] = useState<Shortcut>(
    initialIntent === 'VACATION' ? 'VACATION' : 'ALL_DAY',
  )
  const [startTime, setStartTime] = useState('08:00')
  const [endTime, setEndTime] = useState('12:00')
  const [label, setLabel] = useState(
    initialIntent === 'VACATION' ? 'Vacances' : '',
  )
  const [copyDayOfWeek, setCopyDayOfWeek] = useState(() => {
    const day = weekdayOf(initialDate)
    return weekly.some(range => range.dayOfWeek === day)
      ? day
      : (weekly[0]?.dayOfWeek ?? 1)
  })

  const chooseIntent = (value: ExceptionIntent) => {
    setIntent(value)
    setShortcut(value === 'OPEN' ? 'CUSTOM' : 'ALL_DAY')
  }

  const copies = shortcut === 'COPY_WEEKLY'
  const days = from && to ? dateKeysInRange(from, to) : []
  const timed = shortcut === 'CUSTOM'
  const proposed = copies
    ? weekly
        .filter(range => range.dayOfWeek === copyDayOfWeek)
        .map(({ startMinute, endMinute }) => ({
          dateKey: from,
          startMinute,
          endMinute,
        }))
    : days.map(dateKey => ({
        dateKey,
        startMinute: timed ? minuteFromTime(startTime) : 0,
        endMinute: timed ? minuteFromTime(endTime) : 24 * 60,
      }))

  const problem =
    !from || (!copies && !to)
      ? 'Il manque une date'
      : !copies && to < from
        ? 'La dernière date doit venir après la première'
        : !copies && days.length > MAX_DAYS
          ? `${MAX_DAYS} jours au maximum. Ajoutez la suite dans une deuxième période.`
          : timed && minuteFromTime(startTime) >= minuteFromTime(endTime)
            ? 'L’heure de fin doit venir après l’heure de début'
            : !proposed.length
              ? 'Aucun jour habituel n’a d’heures à reprendre'
              : intent === 'OPEN' &&
                  hasAvailabilityExceptionOverlap(proposed, segments)
                ? 'Une fermeture ou une ouverture existe déjà à ce moment. Supprimez-la d’abord, ou changez les dates.'
                : // Une fermeture peut couvrir une ouverture ou une pause.
                  intent !== 'OPEN' &&
                    isAlreadyClosed(
                      proposed,
                      segments.filter(({ type }) => type === 'UNAVAILABLE'),
                    )
                  ? 'C’est déjà fermé à ce moment'
                  : null

  const visitCount =
    problem || intent === 'OPEN'
      ? 0
      : countVisitsByDay(proposed, upcoming).reduce(
          (total, { count }) => total + count,
          0,
        )

  const submit = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    if (problem) return
    const formData = new FormData(event.currentTarget)
    startTransition(async () => {
      const result = await createAvailabilityException(formData)
      onSaved(
        from,
        result.ok ? undefined : (result.error ?? 'invalid-exception'),
      )
    })
  }

  return (
    <form onSubmit={submit} className="space-y-6">
      <input type="hidden" name="shortcut" value={shortcut} />
      <input
        type="hidden"
        name="type"
        value={intent === 'OPEN' ? 'AVAILABLE' : 'UNAVAILABLE'}
      />
      {intent === 'VACATION' ? null : (
        <Choices
          legend="Que voulez-vous faire ?"
          value={intent}
          onChange={chooseIntent}
          options={[
            ['CLOSE', 'Fermer'],
            ['OPEN', 'Ouvrir en dehors de vos heures'],
          ]}
        />
      )}

      <div className="grid grid-cols-2 gap-3">
        <FormField
          controlId="exception-date"
          label={copies ? 'Le' : 'Du'}
          className={copies ? 'col-span-2' : undefined}
        >
          <input
            id="exception-date"
            name="date"
            type="date"
            required
            value={from}
            onChange={event => {
              const dateKey = event.target.value
              setFrom(dateKey)
              if (!dateKey) return
              if (intent === 'VACATION') setTo(addLocalDays(dateKey, 6))
              else if (!to || to < dateKey || to === from) setTo(dateKey)
            }}
            className={formControlClass}
          />
        </FormField>
        {copies ? (
          <input type="hidden" name="endDate" value={from} />
        ) : (
          <FormField controlId="exception-end-date" label="Au">
            <input
              id="exception-end-date"
              name="endDate"
              type="date"
              required
              min={from}
              value={to}
              onChange={event => setTo(event.target.value)}
              className={formControlClass}
            />
          </FormField>
        )}
      </div>

      {intent === 'CLOSE' ? (
        <Choices
          legend="Combien de temps ?"
          value={shortcut}
          onChange={setShortcut}
          options={[
            ['ALL_DAY', 'Toute la journée'],
            ['CUSTOM', 'Quelques heures'],
          ]}
        />
      ) : intent === 'OPEN' ? (
        <Choices
          legend="À quelles heures ?"
          value={shortcut}
          onChange={setShortcut}
          options={[
            ['CUSTOM', 'Choisir les heures'],
            ['COPY_WEEKLY', 'Comme un jour habituel'],
          ]}
        />
      ) : null}

      {copies ? (
        <FormField controlId="exception-copy-day" label="Comme le">
          <select
            id="exception-copy-day"
            name="copyDayOfWeek"
            value={copyDayOfWeek}
            onChange={event => setCopyDayOfWeek(Number(event.target.value))}
            className={formControlClass}
          >
            {[1, 2, 3, 4, 5, 6, 0].map(day => {
              const ranges = weekly.filter(range => range.dayOfWeek === day)
              return ranges.length ? (
                <option key={day} value={day}>
                  {WEEKDAYS[day]}, {formatRanges(ranges)}
                </option>
              ) : null
            })}
          </select>
        </FormField>
      ) : null}

      {timed ? (
        <div className="grid grid-cols-2 gap-3">
          <FormField controlId="exception-start-time" label="De">
            <input
              id="exception-start-time"
              name="startTime"
              type="time"
              step={900}
              required
              value={startTime}
              onChange={event => setStartTime(event.target.value)}
              className={formControlClass}
            />
          </FormField>
          <FormField controlId="exception-end-time" label="À">
            <input
              id="exception-end-time"
              name="endTime"
              type="time"
              step={900}
              required
              value={endTime}
              onChange={event => setEndTime(event.target.value)}
              className={formControlClass}
            />
          </FormField>
        </div>
      ) : (
        <>
          <input type="hidden" name="startTime" value="" />
          <input type="hidden" name="endTime" value="" />
        </>
      )}

      <FormField
        controlId="exception-label"
        label="Raison"
        optional
        help="Pour vous, elle n’apparaît pas sur le site"
      >
        <input
          id="exception-label"
          name="label"
          maxLength={120}
          value={label}
          onChange={event => setLabel(event.target.value)}
          className={formControlClass}
        />
      </FormField>

      {problem ? <ErrorNote>{problem}</ErrorNote> : null}
      {visitCount ? (
        <Notice tone="warning">
          {visitCount === 1
            ? 'Un rendez-vous est déjà pris à ce moment. Il reste prévu : vous pourrez prévenir la personne depuis la liste, sous le calendrier.'
            : `${visitCount} rendez-vous sont déjà pris à ce moment. Ils restent prévus : vous pourrez prévenir les personnes depuis la liste, sous le calendrier.`}
        </Notice>
      ) : null}
      <Button
        type="submit"
        size="lg"
        disabled={pending || Boolean(problem)}
        className="w-full"
      >
        {pending ? 'Un instant…' : submitLabels[intent]}
      </Button>
    </form>
  )
}
