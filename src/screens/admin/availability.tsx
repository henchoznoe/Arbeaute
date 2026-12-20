import { Clock3, Plus, Trash2 } from 'lucide-react'
import { useLoaderData, useSearchParams } from 'react-router'
import { AdminPage, AdminPageHeader } from '@/components/admin/admin-page'
import { AvailabilityExceptionCalendar } from '@/components/admin/availability-exception-calendar'
import { AvailabilitySections } from '@/components/admin/availability-sections'
import { FormField, formControlClass } from '@/components/ui/form-field'
import { SubmitButton } from '@/components/ui/submit-button'
import {
  createWeeklyAvailability,
  deleteWeeklyAvailability,
} from '@/lib/actions/admin-agenda'
import {
  addLocalMonths,
  getMonthCalendarDateKeys,
  groupAvailabilityExceptions,
  toAvailabilityCalendarSegment,
} from '@/lib/admin/availability-calendar'
import { useRefresh } from '@/lib/api/refresh'
import { formatCalendarMonth } from '@/lib/reservation/calendar-view'
import type { AvailabilityResponse } from '@/pages/admin/availability'

const days = [
  { value: 1, label: 'Lundi' },
  { value: 2, label: 'Mardi' },
  { value: 3, label: 'Mercredi' },
  { value: 4, label: 'Jeudi' },
  { value: 5, label: 'Vendredi' },
  { value: 6, label: 'Samedi' },
  { value: 0, label: 'Dimanche' },
]

const minuteLabel = (minute: number) =>
  `${Math.floor(minute / 60)
    .toString()
    .padStart(2, '0')}:${(minute % 60).toString().padStart(2, '0')}`

const fieldClass = `${formControlClass} min-w-0`

const errorMessages: Record<string, string> = {
  'invalid-range':
    'L’heure de fin doit être après l’heure de début. Corrigez les deux heures et réessayez.',
  'overlap-range':
    'Cet horaire se superpose à un autre du même jour. Modifiez-le ou supprimez d’abord celui qui existe.',
  'invalid-exception':
    'La date ou les heures saisies ne sont pas valables. Vérifiez le jour, l’heure de début et l’heure de fin.',
  'overlap-exception':
    'Cette période se superpose à une ouverture ou une fermeture déjà enregistrée. Supprimez-la d’abord, ou choisissez d’autres heures.',
  'range-too-long':
    'La période dépasse 180 jours. Découpez-la en plusieurs périodes plus courtes.',
}

const AvailabilityScreen = () => {
  const data = useLoaderData<AvailabilityResponse>()
  const router = useRefresh()
  const [searchParams, setSearchParams] = useSearchParams()
  const error = searchParams.get('error')
  const { today, monthKey, weekly } = data
  const exceptions = data.exceptions.map(exception => ({
    ...exception,
    startsAt: new Date(exception.startsAt),
    endsAt: new Date(exception.endsAt),
  }))
  const calendarDateKeys = getMonthCalendarDateKeys(monthKey)

  /** Un refus s'affiche en tête de page ; une réussite l'efface. */
  const showResult = (result: { ok: boolean; error?: string }) => {
    setSearchParams(params => {
      if (result.ok) params.delete('error')
      else params.set('error', result.error ?? 'invalid-range')
      return params
    })
    router.refresh()
  }

  const addWeekly = async (formData: FormData) =>
    showResult(
      await createWeeklyAvailability({
        dayOfWeek: Number(formData.get('dayOfWeek')),
        startTime: String(formData.get('startTime') ?? ''),
        endTime: String(formData.get('endTime') ?? ''),
      }),
    )

  const removeWeekly = async (id: string) =>
    showResult(await deleteWeeklyAvailability(id))

  const segments = exceptions.map(toAvailabilityCalendarSegment)
  const calendarDateKeySet = new Set(calendarDateKeys)
  const visibleGroupIds = new Set(
    segments
      .filter(segment => calendarDateKeySet.has(segment.dateKey))
      .map(segment => segment.groupId),
  )
  const groups = groupAvailabilityExceptions(exceptions).filter(group =>
    visibleGroupIds.has(group.groupId),
  )
  const calendarDays = calendarDateKeys.map(dateKey => ({
    dateKey,
    dayNumber: String(Number(dateKey.slice(-2))),
    inMonth: dateKey.startsWith(monthKey),
    isToday: dateKey === today,
    segments: segments.filter(segment => segment.dateKey === dateKey),
  }))
  const monthLabel = formatCalendarMonth(monthKey)

  return (
    <AdminPage>
      <AdminPageHeader
        backHref="/admin/settings"
        backLabel="Réglages"
        eyebrow="Arbeauté"
        title="Horaires"
        icon={Clock3}
        description="Gérez la semaine habituelle, les vacances et les ouvertures spéciales."
      />

      {error && errorMessages[error] ? (
        <p
          role="alert"
          className="mt-6 rounded-2xl border border-brand-line bg-brand-subtle p-4 text-sm text-brand-strong"
        >
          {errorMessages[error]}
        </p>
      ) : null}

      <AvailabilitySections
        exceptions={
          <AvailabilityExceptionCalendar
            monthKey={monthKey}
            monthLabel={monthLabel}
            previousMonth={addLocalMonths(monthKey, -1)}
            nextMonth={addLocalMonths(monthKey, 1)}
            days={calendarDays}
            segments={segments}
            groups={groups}
            weekly={weekly.map(range => ({
              dayOfWeek: range.dayOfWeek,
              startMinute: range.startMinute,
              endMinute: range.endMinute,
            }))}
          />
        }
        weekly={
          <section className="overflow-hidden rounded-2xl border bg-card shadow-sm">
            <div className="border-b px-4 py-3">
              <h2 className="font-semibold">Semaine habituelle</h2>
              <p className="mt-1 text-xs text-muted-foreground">
                Touchez un jour pour voir ou changer ses heures.
              </p>
            </div>
            <div className="divide-y">
              {days.map(day => {
                const ranges = weekly.filter(
                  range => range.dayOfWeek === day.value,
                )
                return (
                  <details key={day.value} className="group">
                    <summary className="flex min-h-14 cursor-pointer list-none items-center justify-between gap-3 px-4 py-2 [&::-webkit-details-marker]:hidden">
                      <span className="font-semibold">{day.label}</span>
                      <span className="text-sm text-muted-foreground">
                        {ranges.length
                          ? ranges
                              .map(
                                range =>
                                  `${minuteLabel(range.startMinute)}–${minuteLabel(range.endMinute)}`,
                              )
                              .join(', ')
                          : 'Fermé'}
                      </span>
                    </summary>
                    <div className="border-t bg-muted/20 p-4">
                      {ranges.length ? (
                        <div className="flex flex-wrap gap-2">
                          {ranges.map(range => (
                            <form
                              key={range.id}
                              action={() => removeWeekly(range.id)}
                              className="flex min-h-11 items-center gap-2 rounded-xl border bg-background pl-3 text-sm"
                            >
                              <span>
                                {minuteLabel(range.startMinute)}–
                                {minuteLabel(range.endMinute)}
                              </span>
                              <SubmitButton
                                aria-label={`Supprimer l’horaire du ${day.label}`}
                                variant="ghost"
                                size="icon"
                                className="text-muted-foreground"
                              >
                                <Trash2 className="size-4" />
                              </SubmitButton>
                            </form>
                          ))}
                        </div>
                      ) : (
                        <p className="text-sm text-muted-foreground">
                          L’institut est fermé ce jour-là.
                        </p>
                      )}
                      <form
                        action={addWeekly}
                        className="mt-4 grid gap-3 sm:grid-cols-[1fr_1fr_auto]"
                      >
                        <input
                          type="hidden"
                          name="dayOfWeek"
                          value={day.value}
                        />
                        <FormField
                          controlId={`weekly-start-${day.value}`}
                          label="Début"
                        >
                          <input
                            id={`weekly-start-${day.value}`}
                            name="startTime"
                            type="time"
                            step={900}
                            defaultValue="08:00"
                            required
                            className={fieldClass}
                          />
                        </FormField>
                        <FormField
                          controlId={`weekly-end-${day.value}`}
                          label="Fin"
                        >
                          <input
                            id={`weekly-end-${day.value}`}
                            name="endTime"
                            type="time"
                            step={900}
                            defaultValue="11:30"
                            required
                            className={fieldClass}
                          />
                        </FormField>
                        <SubmitButton pendingLabel="Ajout…" className="mt-auto">
                          <Plus className="size-4" /> Ajouter
                        </SubmitButton>
                      </form>
                    </div>
                  </details>
                )
              })}
            </div>
          </section>
        }
      />
    </AdminPage>
  )
}

export default AvailabilityScreen
