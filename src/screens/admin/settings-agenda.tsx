import { CalendarDays } from 'lucide-react'
import { useState } from 'react'
import { useLoaderData } from 'react-router'
import {
  AdminPage,
  AdminPageAside,
  AdminPageColumns,
  AdminPageHeader,
} from '@/components/admin/admin-page'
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
        eyebrow="Arbeauté"
        title="Agenda"
        icon={CalendarDays}
        description="Choisissez les jours montrés dans la vue semaine sur ordinateur."
      />

      <AdminPageColumns>
        <AdminPageAside>
          {status === 'saved' ? (
            <p
              role="status"
              className="rounded-2xl border border-success-line bg-success-subtle p-4 text-sm leading-relaxed text-success-strong"
            >
              Les jours affichés ont été enregistrés.
            </p>
          ) : null}
          {status === 'error' ? (
            <p
              role="alert"
              className="rounded-2xl border border-destructive/30 bg-destructive/10 p-4 text-sm leading-relaxed text-destructive"
            >
              Rien n’a été enregistré : gardez au moins un jour affiché, puis
              réessayez.
            </p>
          ) : null}
          <div className="rounded-2xl border bg-card p-4 text-sm leading-relaxed text-muted-foreground">
            <p className="font-semibold text-foreground">Bon à savoir</p>
            <p className="mt-2">
              Un jour décoché disparaît de la vue semaine sur ordinateur. Aucun
              rendez-vous n’est supprimé, et les onglets du téléphone continuent
              d’afficher les sept jours.
            </p>
          </div>
        </AdminPageAside>

        {/* Recréé quand les jours relus changent, pour afficher l'état enregistré. */}
        <form
          key={settings.visibleDays.join()}
          action={save}
          className="min-w-0 rounded-3xl border bg-card p-5 shadow-sm sm:p-7"
        >
          <fieldset>
            <legend className="text-sm font-medium">Jours affichés</legend>
            <div className="mt-4 grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
              {AGENDA_DAY_ORDER.map(day => (
                <label
                  key={day}
                  className="flex min-h-11 cursor-pointer items-center gap-3 rounded-xl border px-4 text-sm font-medium transition hover:bg-muted"
                >
                  <input
                    type="checkbox"
                    name="visibleDays"
                    value={day}
                    defaultChecked={settings.visibleDays.includes(day)}
                    className="size-5 accent-primary"
                  />
                  {AGENDA_DAY_LABELS[day]}
                </label>
              ))}
            </div>
          </fieldset>

          <SubmitButton
            pendingLabel="Enregistrement…"
            className="mt-7 w-full sm:w-auto"
          >
            Enregistrer les jours affichés
          </SubmitButton>
        </form>
      </AdminPageColumns>
    </AdminPage>
  )
}

export default AgendaSettingsScreen
