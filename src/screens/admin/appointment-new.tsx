import { useLoaderData, useLocation } from 'react-router'
import { AdminPage, AdminPageHeader } from '@/components/admin/admin-page'
import { AppointmentWizard } from '@/components/admin/appointment-wizard'
import type { NewAppointmentResponse } from '@/pages/admin/appointment-new'

const NewAppointmentScreen = () => {
  const data = useLoaderData<NewAppointmentResponse>()
  // Chaque arrivée repart de zéro, même depuis un parcours déjà terminé.
  const { key } = useLocation()

  return (
    <AdminPage>
      <AdminPageHeader
        title="Nouveau rendez-vous"
        description={
          data.package
            ? `${data.package.name} : ${data.package.remainingCredits} séance${data.package.remainingCredits > 1 ? 's' : ''} à prendre`
            : undefined
        }
      />
      <AppointmentWizard key={key} data={data} />
    </AdminPage>
  )
}

export default NewAppointmentScreen
