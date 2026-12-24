import { useLoaderData, useNavigation } from 'react-router'
import {
  AdminPage,
  AdminPageHeader,
  Notice,
} from '@/components/admin/admin-page'
import { CustomerCallButton } from '@/components/admin/customer-call-button'
import { RescheduleForm } from '@/components/admin/reschedule-form'
import {
  formatAppointmentDate,
  formatSlotTime,
  formatUpcomingMoment,
} from '@/lib/reservation/time'
import { capitalizeFirst } from '@/lib/utils/format'
import type { RescheduleData } from '@/pages/admin/appointment-reschedule'

const RescheduleScreen = () => {
  const {
    appointment,
    conflicts,
    days,
    emailExpected,
    from,
    others,
    scope,
    today,
    visitStartsAt,
  } = useLoaderData<RescheduleData>()
  const navigation = useNavigation()
  const name =
    [appointment.customerFirstName, appointment.customerLastName]
      .filter(Boolean)
      .join(' ') || 'Sans nom'
  const wholeVisit = scope === 'visit' && others.length > 0

  return (
    <AdminPage>
      <AdminPageHeader
        backHref={`/admin/appointments/${appointment.id}`}
        backLabel="Rendez-vous"
        title="Déplacer le rendez-vous"
        description={`${name}, ${wholeVisit ? `${others.length + 1} soins` : appointment.serviceNameSnapshot}, prévu${wholeVisit ? 's' : ''} ${formatAppointmentDate(new Date(visitStartsAt))}`}
      />
      {conflicts.length ? (
        <Notice tone="danger" className="mt-5">
          {conflicts.map(conflict => (
            <p key={`${conflict.name}-${conflict.startsAt}`}>
              {conflict.buffersOnly
                ? 'L’installation ou le rangement déborde sur '
                : 'En même temps que '}
              {conflict.name},{' '}
              {formatUpcomingMoment(new Date(conflict.startsAt))} (jusqu’à{' '}
              {formatSlotTime(new Date(conflict.endsAt))})
            </p>
          ))}
        </Notice>
      ) : null}
      <CustomerCallButton
        phone={appointment.customerPhone}
        customerName={capitalizeFirst(name)}
        className="mt-5 max-sm:w-full"
      />
      <RescheduleForm
        appointmentId={appointment.id}
        expectedStartsAt={appointment.startsAt}
        currentStartsAt={visitStartsAt}
        serviceCount={others.length + 1}
        loadedScope={scope}
        today={today}
        from={from}
        days={days}
        loading={navigation.state === 'loading'}
        emailExpected={emailExpected}
      />
    </AdminPage>
  )
}

export default RescheduleScreen
