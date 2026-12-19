import { BadgeCheck } from 'lucide-react'
import { useLoaderData } from 'react-router'
import { AdminAgendaView } from '@/components/admin/admin-agenda-view'
import { AdminPage as AdminPageShell } from '@/components/admin/admin-page'
import { DashboardMetrics } from '@/components/admin/dashboard-metrics'
import { Link } from '@/components/ui/link'
import { buildAdminTimelineDay } from '@/lib/admin/agenda-timeline'
import { buildDashboardMetrics } from '@/lib/admin/dashboard-metrics'
import { formatCalendarDayTitle } from '@/lib/reservation/calendar-view'
import { REALDEALS_NAME } from '@/lib/reservation/realdeals'
import { formatServiceLabel } from '@/lib/reservation/service-label'
import {
  addLocalDays,
  getLocalDateKey,
  getLocalDayOfWeek,
  getLocalWeekDateKeys,
  getLocalWeekStart,
} from '@/lib/reservation/time'
import type { AgendaResponse } from '@/pages/admin/agenda'

const SHORT_DAY_LABELS = ['Di', 'Lu', 'Ma', 'Me', 'Je', 'Ve', 'Sa']

const AdminAgendaPage = () => {
  const data = useLoaderData<AgendaResponse>()
  const { anchor, today } = data
  const weekStart = getLocalWeekStart(anchor)
  const weekDays = getLocalWeekDateKeys(anchor)
  const now = new Date()

  const appointments = data.appointments.map(appointment => ({
    ...appointment,
    startsAt: new Date(appointment.startsAt),
    endsAt: new Date(appointment.endsAt),
    occupiedStartsAt: new Date(appointment.occupiedStartsAt),
    occupiedEndsAt: new Date(appointment.occupiedEndsAt),
    recognisedPackage:
      appointment.recognisedPackagePriceCents === null
        ? null
        : { packagePriceCents: appointment.recognisedPackagePriceCents },
    packageSession: appointment.packageName ? {} : null,
  }))
  const exceptions = data.exceptions.map(exception => ({
    ...exception,
    startsAt: new Date(exception.startsAt),
    endsAt: new Date(exception.endsAt),
  }))

  const timelineDays = weekDays.map(dateKey =>
    buildAdminTimelineDay({
      dateKey,
      today,
      label: formatCalendarDayTitle(dateKey, true),
      shortLabel: SHORT_DAY_LABELS[getLocalDayOfWeek(dateKey)] as string,
      weekly: data.weekly,
      exceptions,
      appointments: appointments.map(appointment => ({
        id: appointment.id,
        startsAt: appointment.startsAt,
        endsAt: appointment.endsAt,
        occupiedStartsAt: appointment.occupiedStartsAt,
        occupiedEndsAt: appointment.occupiedEndsAt,
        preparationMinutes: appointment.preparationMinutes,
        cleanupMinutes: appointment.cleanupMinutes,
        customerName: [
          appointment.customerFirstName,
          appointment.customerLastName,
        ]
          .filter(Boolean)
          .join(' '),
        customerPhone: appointment.customerPhone,
        customerId: appointment.customerId,
        serviceLabel: [
          appointment.hasRealdeals && REALDEALS_NAME,
          formatServiceLabel(
            appointment.serviceNameSnapshot,
            appointment.categoryName,
          ),
          appointment.packageName,
        ]
          .filter(Boolean)
          .join(' · '),
        serviceColor: appointment.serviceColor,
        source: appointment.source,
        status: appointment.status,
      })),
    }),
  )
  const dashboardMetrics = buildDashboardMetrics({
    anchorDateKey: anchor,
    dateKeys: weekDays,
    appointments,
    weekly: data.weekly,
    exceptions,
  })
  const periodLabel = `${formatCalendarDayTitle(weekDays[0] as string)} – ${formatCalendarDayTitle(weekDays.at(-1) as string)}`
  const nextAppointmentId = appointments.find(
    appointment =>
      appointment.status === 'CONFIRMED' &&
      appointment.startsAt >= now &&
      getLocalDateKey(appointment.startsAt) === today,
  )?.id

  return (
    <AdminPageShell>
      <header className="flex min-h-11 items-center justify-between gap-3 border-b pb-3">
        <h1 className="font-heading text-title font-bold">Agenda</h1>
        {data.attentionCount > 0 ? (
          <Link
            href="/admin/a-traiter"
            role="status"
            className="inline-flex min-h-11 shrink-0 items-center gap-2 rounded-full bg-warning-soft px-3 text-sm font-semibold text-warning-strong transition hover:bg-warning-line focus-visible:ring-3 focus-visible:ring-ring/40 focus-visible:outline-none"
          >
            <BadgeCheck className="size-4" />
            {data.attentionCount} à traiter
          </Link>
        ) : null}
      </header>

      <AdminAgendaView
        anchor={anchor}
        today={today}
        previousWeek={addLocalDays(weekStart, -7)}
        nextWeek={addLocalDays(weekStart, 7)}
        days={timelineDays}
        visibleDays={data.visibleDays}
        nextAppointmentId={nextAppointmentId}
      />

      <DashboardMetrics
        metrics={dashboardMetrics}
        anchor={anchor}
        dayCounts={Object.fromEntries(
          timelineDays.map(day => [
            day.dateKey,
            day.appointments.filter(
              a => getLocalDateKey(a.startsAt) === day.dateKey,
            ).length,
          ]),
        )}
        periodLabel={periodLabel}
        selectedDayLabel={formatCalendarDayTitle(anchor, true)}
      />
    </AdminPageShell>
  )
}

export default AdminAgendaPage
