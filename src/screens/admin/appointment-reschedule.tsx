import { CalendarClock } from 'lucide-react'
import { Form, useLoaderData } from 'react-router'
import { AdminPage, AdminPageHeader } from '@/components/admin/admin-page'
import { CustomerCallButton } from '@/components/admin/customer-call-button'
import { RescheduleForm } from '@/components/admin/reschedule-form'
import { Button } from '@/components/ui/button'
import { formControlClass } from '@/components/ui/form-field'
import { Link } from '@/components/ui/link'
import { formatCalendarDayTitle } from '@/lib/reservation/calendar-view'
import { formatAppointmentPrice } from '@/lib/reservation/realdeals'
import {
  addLocalDays,
  formatAppointmentDate,
  formatSlotTime,
} from '@/lib/reservation/time'
import type { RescheduleResponse } from '@/pages/admin/appointment-reschedule'

const RescheduleScreen = () => {
  const { appointment, conflicts, slots, today, from, emailExpected } =
    useLoaderData<RescheduleResponse>()
  const { id } = appointment
  const name =
    [appointment.customerFirstName, appointment.customerLastName]
      .filter(Boolean)
      .join(' ') || 'Sans nom'

  return (
    <AdminPage>
      <AdminPageHeader
        backHref={`/admin/appointments/${id}`}
        backLabel="Rendez-vous"
        title="Déplacer le rendez-vous"
        icon={CalendarClock}
        description="Convenez d’une nouvelle heure avec la personne, puis confirmez le déplacement."
      />
      <section className="mt-4 rounded-2xl border bg-card p-4">
        <h2 className="font-semibold">{name}</h2>
        <p>
          {formatAppointmentDate(new Date(appointment.startsAt))}–
          {formatSlotTime(new Date(appointment.endsAt))}
        </p>
        <p className="text-sm text-muted-foreground">
          {appointment.serviceNameSnapshot} ·{' '}
          {appointment.serviceDurationMinutes} min ·{' '}
          {formatAppointmentPrice(appointment)}
        </p>
        {conflicts.map(conflict => (
          <p
            key={`${conflict.name}-${conflict.startsAt}`}
            className="mt-3 text-sm text-destructive"
          >
            {conflict.buffersOnly
              ? 'Installation ou rangement : se superpose à '
              : 'Se superpose à '}
            {conflict.name},{' '}
            {formatAppointmentDate(new Date(conflict.startsAt))}–
            {formatSlotTime(new Date(conflict.endsAt))}.
          </p>
        ))}
        <CustomerCallButton
          phone={appointment.customerPhone}
          customerName={name}
          className="mt-3 w-full"
        />
      </section>
      <Form className="mt-5 grid gap-2 sm:grid-cols-2">
        <label className="text-sm font-medium" htmlFor="reschedule-date">
          Chercher à partir du
          <input
            id="reschedule-date"
            type="date"
            name="date"
            required
            min={today}
            defaultValue={from}
            key={from}
            className={`${formControlClass} mt-1`}
          />
        </label>
        <Button type="submit" variant="outline" className="self-end">
          Chercher des heures
        </Button>
      </Form>
      <p className="mt-2 text-sm text-muted-foreground">
        Sept jours à partir du {formatCalendarDayTitle(from, true)}.
      </p>
      <RescheduleForm
        appointmentId={id}
        expectedStartsAt={appointment.startsAt}
        slots={slots}
        emailExpected={emailExpected}
      />
      <Button asChild variant="outline" className="mt-4 w-full">
        <Link
          href={`/admin/appointments/${id}/deplacer?date=${addLocalDays(from, 7)}`}
        >
          Chercher les sept jours suivants
        </Link>
      </Button>
    </AdminPage>
  )
}

export default RescheduleScreen
