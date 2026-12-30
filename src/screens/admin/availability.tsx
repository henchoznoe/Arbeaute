import { useLoaderData, useSearchParams } from 'react-router'
import {
  AdminPage,
  AdminPageHeader,
  AdminSection,
} from '@/components/admin/admin-page'
import { AvailabilityExceptionCalendar } from '@/components/admin/availability-exception-calendar'
import { AvailabilityWeek } from '@/components/admin/availability-week'
import { ErrorNote } from '@/components/reservation/wizard-parts'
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

const errorMessages: Record<string, string> = {
  'invalid-range': 'L’heure de fin doit venir après l’heure de début.',
  'overlap-range':
    'Ces heures en recouvrent d’autres le même jour. Retirez d’abord les anciennes.',
  'invalid-exception': 'La date ou les heures ne sont pas justes. Réessayez.',
  'overlap-exception':
    'Une fermeture ou une ouverture existe déjà à ce moment. Supprimez-la d’abord, ou changez les dates.',
  'already-closed': 'C’est déjà fermé à ce moment.',
  'range-too-long':
    '180 jours au maximum. Ajoutez la suite dans une deuxième période.',
  network:
    'La connexion a été interrompue. Vérifiez le réseau, puis réessayez.',
  failed: 'L’enregistrement n’a pas abouti. Réessayez dans un instant.',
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
  const upcoming = data.upcoming.map(visit => ({
    ...visit,
    startsAt: new Date(visit.startsAt),
    endsAt: new Date(visit.endsAt),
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

  return (
    <AdminPage>
      <AdminPageHeader
        backHref="/admin/settings"
        backLabel="Réglages"
        title="Horaires"
      />
      {error && errorMessages[error] ? (
        <ErrorNote>{errorMessages[error]}</ErrorNote>
      ) : null}

      <AdminSection
        title="Semaine habituelle"
        description="Touchez un jour pour changer ses heures. Les rendez-vous déjà pris ne bougent pas."
        className="mt-7"
      >
        <AvailabilityWeek
          weekly={weekly}
          onAdd={addWeekly}
          onRemove={removeWeekly}
        />
      </AdminSection>

      <AdminSection
        title="Vacances et jours particuliers"
        description="Ils passent avant la semaine habituelle"
      >
        <AvailabilityExceptionCalendar
          today={today}
          monthKey={monthKey}
          monthLabel={formatCalendarMonth(monthKey)}
          previousMonth={addLocalMonths(monthKey, -1)}
          nextMonth={addLocalMonths(monthKey, 1)}
          days={calendarDays}
          segments={segments}
          groups={groups}
          weekly={weekly}
          upcoming={upcoming}
        />
      </AdminSection>
    </AdminPage>
  )
}

export default AvailabilityScreen
