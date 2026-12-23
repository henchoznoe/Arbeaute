import { useLoaderData } from 'react-router'
import { AdminAgendaView } from '@/components/admin/admin-agenda-view'
import { AdminPage } from '@/components/admin/admin-page'
import { AgendaAttention } from '@/components/admin/agenda-attention'
import { DashboardMetrics } from '@/components/admin/dashboard-metrics'
import { buildAdminTimelineDay } from '@/lib/admin/agenda-timeline'
import { buildDashboardMetrics } from '@/lib/admin/dashboard-metrics'
import { formatCalendarDayTitle } from '@/lib/reservation/calendar-view'
import { REALDEALS_NAME } from '@/lib/reservation/realdeals'
import { formatServiceLabel } from '@/lib/reservation/service-label'
import { getLocalDayOfWeek, getLocalWeekDateKeys } from '@/lib/reservation/time'
import type { AgendaData } from '@/pages/admin/agenda'

const SHORT_DAY_LABELS = ['Di', 'Lu', 'Ma', 'Me', 'Je', 'Ve', 'Sa']

const AgendaScreen = () => {
  const data = useLoaderData<AgendaData>()
  const { anchor, today } = data
  const weekDays = getLocalWeekDateKeys(anchor)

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
        visitId: appointment.visitId,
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
        source: appointment.source,
        status: appointment.status,
      })),
    }),
  )
  const dashboardMetrics = buildDashboardMetrics({
    dateKeys: weekDays,
    appointments,
    weekly: data.weekly,
    exceptions,
  })

  return (
    <AdminPage wide>
      <AgendaAttention attention={data.attention} />
      <AdminAgendaView
        anchor={anchor}
        today={today}
        days={timelineDays}
        visibleDays={data.visibleDays}
      />
      <DashboardMetrics metrics={dashboardMetrics} />
    </AdminPage>
  )
}

export default AgendaScreen
