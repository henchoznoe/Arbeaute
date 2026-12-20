import { SlidersHorizontal } from 'lucide-react'
import { useState } from 'react'
import { useLoaderData } from 'react-router'
import {
  AdminPage,
  AdminPageAside,
  AdminPageColumns,
  AdminPageHeader,
} from '@/components/admin/admin-page'
import { FormField, formControlClass } from '@/components/ui/form-field'
import { SubmitButton } from '@/components/ui/submit-button'
import { saveBookingSettings } from '@/lib/actions/admin-settings'
import { SLOT_INTERVAL_OPTIONS } from '@/lib/admin/agenda-settings'
import {
  describeBookingHorizon,
  describeBookingNotice,
  describeLateRequestFloor,
  describeLateRequests,
  describeSlotInterval,
  formatSlotIntervalLabel,
} from '@/lib/admin/booking-settings-wording'
import { useRefresh } from '@/lib/api/refresh'
import type { BookingSettingsResponse } from '@/pages/admin/settings-booking'

const BookingSettingsScreen = () => {
  const { settings } = useLoaderData<BookingSettingsResponse>()
  const router = useRefresh()
  const [status, setStatus] = useState<'saved' | 'error' | null>(null)

  // Une case décochée ne poste rien : l'absence vaut « non ».
  const save = async (formData: FormData) => {
    const ok = await saveBookingSettings({
      minBookingNoticeHours: Number(formData.get('minBookingNoticeHours')),
      bookingHorizonMonths: Number(formData.get('bookingHorizonMonths')),
      slotIntervalMinutes: Number(formData.get('slotIntervalMinutes')),
      lateRequestsEnabled: formData.get('lateRequestsEnabled') === 'on',
      lateRequestFloorHours: Number(formData.get('lateRequestFloorHours')),
    })
    setStatus(ok ? 'saved' : 'error')
    if (ok) router.refresh()
  }

  return (
    <AdminPage>
      <AdminPageHeader
        backHref="/admin/settings"
        backLabel="Réglages"
        eyebrow="Arbeauté"
        title="Règles de réservation"
        icon={SlidersHorizontal}
        description="Choisissez ce qui peut être réservé directement sur le site."
      />

      <AdminPageColumns>
        <AdminPageAside>
          {status === 'saved' ? (
            <p
              role="status"
              className="rounded-2xl border border-success-line bg-success-subtle p-4 text-sm leading-relaxed text-success-strong"
            >
              Les règles de réservation ont été enregistrées.
            </p>
          ) : null}
          {status === 'error' ? (
            <p
              role="alert"
              className="rounded-2xl border border-destructive/30 bg-destructive/10 p-4 text-sm leading-relaxed text-destructive"
            >
              Rien n’a été enregistré. Le délai en heures doit rester plus court
              que la période pendant laquelle on peut réserver. Réduisez-le, ou
              augmentez le nombre de mois.
            </p>
          ) : null}
          <div className="rounded-2xl border bg-card p-4 text-sm leading-relaxed text-muted-foreground">
            <p className="font-semibold text-foreground">Bon à savoir</p>
            <p className="mt-2">
              Quel que soit l’espacement choisi, le site vérifie toujours que la
              durée complète du soin tient, temps d’installation et de rangement
              compris. Vous ne risquez pas de vous retrouver avec deux
              rendez-vous collés.
            </p>
          </div>
        </AdminPageAside>

        {/* La clé recrée le formulaire quand les règles relues changent :
            sans elle, React le remet aux valeurs d'avant l'enregistrement. */}
        <form
          key={JSON.stringify(settings)}
          action={save}
          className="min-w-0 rounded-3xl border bg-card p-5 shadow-sm sm:p-7"
        >
          <div className="grid gap-5 sm:grid-cols-2">
            <FormField
              controlId="booking-notice"
              label="Combien de temps à l’avance réserver"
              help={describeBookingNotice(settings.minBookingNoticeHours)}
              helpId="booking-notice-help"
            >
              <div className="relative">
                <input
                  id="booking-notice"
                  name="minBookingNoticeHours"
                  type="number"
                  min={0}
                  max={720}
                  required
                  defaultValue={settings.minBookingNoticeHours}
                  aria-describedby="booking-notice-help"
                  className={`${formControlClass} w-full pr-20`}
                />
                <span className="pointer-events-none absolute inset-y-0 right-3 flex items-center text-sm text-muted-foreground">
                  heures
                </span>
              </div>
            </FormField>

            <FormField
              controlId="booking-horizon"
              label="Jusqu’à quand on peut réserver"
              help={describeBookingHorizon(settings.bookingHorizonMonths)}
              helpId="booking-horizon-help"
            >
              <div className="relative">
                <input
                  id="booking-horizon"
                  name="bookingHorizonMonths"
                  type="number"
                  min={1}
                  max={12}
                  required
                  defaultValue={settings.bookingHorizonMonths}
                  aria-describedby="booking-horizon-help"
                  className={`${formControlClass} w-full pr-16`}
                />
                <span className="pointer-events-none absolute inset-y-0 right-3 flex items-center text-sm text-muted-foreground">
                  mois
                </span>
              </div>
            </FormField>

            <FormField
              controlId="slot-interval"
              label="Espacement des heures proposées"
              help={describeSlotInterval(settings.slotIntervalMinutes)}
              helpId="slot-interval-help"
            >
              <select
                id="slot-interval"
                name="slotIntervalMinutes"
                required
                defaultValue={settings.slotIntervalMinutes}
                aria-describedby="slot-interval-help"
                className={formControlClass}
              >
                {SLOT_INTERVAL_OPTIONS.map(minutes => (
                  <option key={minutes} value={minutes}>
                    {formatSlotIntervalLabel(minutes)}
                  </option>
                ))}
              </select>
            </FormField>

            <label className="flex min-h-11 items-start gap-3 rounded-xl border bg-background p-3 text-sm font-medium focus-within:ring-3 focus-within:ring-ring/40 sm:col-span-2">
              <input
                name="lateRequestsEnabled"
                type="checkbox"
                className="mt-0.5 size-5 accent-primary"
                defaultChecked={settings.lateRequestsEnabled}
                aria-describedby="late-requests-help"
              />
              <span>
                Accepter les demandes de dernière minute
                <span
                  id="late-requests-help"
                  className="mt-1 block text-xs leading-relaxed font-normal text-muted-foreground"
                >
                  {describeLateRequests(
                    settings.lateRequestsEnabled,
                    settings.minBookingNoticeHours,
                    settings.lateRequestFloorHours,
                  )}
                </span>
              </span>
            </label>

            <FormField
              controlId="late-request-floor"
              label="Délai minimum d’une demande"
              help={describeLateRequestFloor(settings.lateRequestFloorHours)}
              helpId="late-request-floor-help"
            >
              <div className="relative">
                <input
                  id="late-request-floor"
                  name="lateRequestFloorHours"
                  type="number"
                  min={0}
                  max={240}
                  required
                  defaultValue={settings.lateRequestFloorHours}
                  aria-describedby="late-request-floor-help"
                  className={`${formControlClass} w-full pr-20`}
                />
                <span className="pointer-events-none absolute inset-y-0 right-3 flex items-center text-sm text-muted-foreground">
                  heures
                </span>
              </div>
            </FormField>
          </div>

          <SubmitButton
            pendingLabel="Enregistrement…"
            className="mt-7 w-full sm:w-auto"
          >
            Enregistrer les règles
          </SubmitButton>
        </form>
      </AdminPageColumns>
    </AdminPage>
  )
}

export default BookingSettingsScreen
