import { useState } from 'react'
import { useLoaderData } from 'react-router'
import {
  AdminPage,
  AdminPageHeader,
  CheckRow,
  Notice,
} from '@/components/admin/admin-page'
import { ErrorNote } from '@/components/reservation/wizard-parts'
import { SubmitButton } from '@/components/ui/submit-button'
import { saveAgendaSettings } from '@/lib/actions/admin-settings'
import {
  AGENDA_DAY_LABELS,
  AGENDA_DAY_ORDER,
} from '@/lib/admin/agenda-settings'
import { useRefresh } from '@/lib/api/refresh'
import type { AgendaSettingsResponse } from '@/pages/admin/settings-agenda'

const AgendaSettingsScreen = () => {
  const settings = useLoaderData<AgendaSettingsResponse>()
  const router = useRefresh()
  const [status, setStatus] = useState<'saved' | 'error' | null>(null)

  const save = async (formData: FormData) => {
    const ok = await saveAgendaSettings(
      formData.getAll('visibleDays').map(Number),
    )
    setStatus(ok ? 'saved' : 'error')
    if (ok) router.refresh()
  }

  return (
    <AdminPage>
      <AdminPageHeader
        backHref="/admin/settings"
        backLabel="Réglages"
        title="Jours de l’agenda"
        description="Un jour décoché n’apparaît plus dans la semaine. Ses rendez-vous restent, et la vue par jour les montre toujours."
      />

      {/* Recréé quand les jours relus changent, pour afficher l'état enregistré. */}
      <form key={settings.visibleDays.join()} action={save} className="mt-6">
        <fieldset>
          <legend className="sr-only">Jours affichés</legend>
          <div className="divide-y border-y">
            {AGENDA_DAY_ORDER.map(day => (
              <CheckRow
                key={day}
                name="visibleDays"
                value={day}
                defaultChecked={settings.visibleDays.includes(day)}
                label={AGENDA_DAY_LABELS[day]}
              />
            ))}
          </div>
        </fieldset>
        {status === 'saved' ? (
          <Notice tone="success" className="mt-5">
            Les jours sont enregistrés
          </Notice>
        ) : status === 'error' ? (
          <ErrorNote>
            Rien n’a été enregistré. Gardez au moins un jour coché, puis
            réessayez.
          </ErrorNote>
        ) : null}
        <SubmitButton
          size="lg"
          pendingLabel="Un instant…"
          className="mt-6 w-full sm:w-auto"
        >
          Enregistrer
        </SubmitButton>
      </form>
    </AdminPage>
  )
}

export default AgendaSettingsScreen
