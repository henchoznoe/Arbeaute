import { CalendarPlus } from 'lucide-react'
import { useLoaderData } from 'react-router'
import { AdminPage, AdminPageHeader } from '@/components/admin/admin-page'
import { AppointmentForm } from '@/components/admin/appointment-form'
import type { NewAppointmentResponse } from '@/pages/admin/appointment-new'

const descriptions: Record<NewAppointmentResponse['mode'], string> = {
  empty: 'Choisissez le soin, l’heure et le client.',
  duplicate: 'Le soin et le client sont repris. Choisissez une nouvelle heure.',
  customer: 'Le client est repris. Choisissez le soin et l’heure.',
  package: '',
}

const NewAppointmentScreen = () => {
  const data = useLoaderData<NewAppointmentResponse>()
  const { appointment } = data

  return (
    <AdminPage>
      <AdminPageHeader
        backHref={
          data.package
            ? `/admin/customer-packages/${data.package.id}`
            : `/admin?date=${data.date}`
        }
        backLabel={data.package ? 'Forfait' : 'Agenda'}
        eyebrow="Arbeauté"
        title="Nouveau rendez-vous"
        icon={CalendarPlus}
        description={
          data.package
            ? `Planifiez une ou plusieurs séances incluses dans ${data.package.name}.`
            : descriptions[data.mode]
        }
      />
      <div className="mt-4">
        <AppointmentForm
          key={`new-${data.mode}-${appointment.customerPackageId ?? ''}-${data.date}-${data.time}`}
          services={data.services}
          appointment={{
            serviceId: appointment.serviceId ?? undefined,
            customerPackageId: appointment.customerPackageId ?? undefined,
            hasRealdeals: appointment.hasRealdeals,
            packageName: appointment.packageName ?? undefined,
            remainingPackageCredits:
              appointment.remainingPackageCredits ?? undefined,
            date: appointment.date,
            time: appointment.time,
            firstName: appointment.firstName,
            lastName: appointment.lastName ?? undefined,
            email: appointment.email,
            phone: appointment.phone,
          }}
        />
      </div>
    </AdminPage>
  )
}

export default NewAppointmentScreen
