import { Coffee } from 'lucide-react'
import { useState } from 'react'
import { useLoaderData, useLocation } from 'react-router'
import { AdminPage, AdminPageHeader } from '@/components/admin/admin-page'
import { AppointmentWizard } from '@/components/admin/appointment-wizard'
import { PauseForm } from '@/components/admin/pause-form'
import { Button } from '@/components/ui/button'
import type { NewAppointmentResponse } from '@/pages/admin/appointment-new'

const NewAppointmentScreen = () => {
  const data = useLoaderData<NewAppointmentResponse>()
  // Chaque arrivée repart de zéro, même depuis un parcours déjà terminé.
  const { key } = useLocation()
  const [pausedKey, setPausedKey] = useState<string | null>(null)

  if (pausedKey === key)
    return (
      <AdminPage>
        <AdminPageHeader title="Pause ou absence" />
        <PauseForm
          date={data.date}
          time={data.time}
          onCancel={() => setPausedKey(null)}
        />
      </AdminPage>
    )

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
      {data.mode === 'empty' ? (
        <Button
          type="button"
          variant="outline"
          onClick={() => setPausedKey(key)}
          className="mt-4"
        >
          <Coffee className="size-5" /> Plutôt une pause ou une absence
        </Button>
      ) : null}
      <AppointmentWizard key={key} data={data} />
    </AdminPage>
  )
}

export default NewAppointmentScreen
