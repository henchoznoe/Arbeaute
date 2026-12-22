import { useState } from 'react'
import { useLoaderData } from 'react-router'
import {
  AdminPage,
  AdminPageHeader,
  CheckRow,
  Notice,
} from '@/components/admin/admin-page'
import { FormSection, SaveBar } from '@/components/admin/form-section'
import { ErrorNote } from '@/components/reservation/wizard-parts'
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

/** Un nombre suivi de son unité, et l'exemple qui suit la valeur saisie. */
const NumberField = ({
  id,
  label,
  unit,
  help,
  value,
  min,
  max,
  onChange,
}: Readonly<{
  id: string
  label: string
  unit: string
  help: string
  value: number
  min: number
  max: number
  onChange: (value: number) => void
}>) => (
  <FormField controlId={id} label={label} help={help} helpId={`${id}-help`}>
    <span className="flex items-center gap-3 font-normal">
      <input
        id={id}
        type="number"
        inputMode="numeric"
        min={min}
        max={max}
        required
        value={Number.isNaN(value) ? '' : value}
        onChange={event => onChange(event.target.valueAsNumber)}
        aria-describedby={`${id}-help`}
        className={`${formControlClass} w-28!`}
      />
      {unit}
    </span>
  </FormField>
)

const BookingSettingsScreen = () => {
  const { settings } = useLoaderData<BookingSettingsResponse>()
  const router = useRefresh()
  // Les exemples suivent la saisie : on lit ce que le réglage fera avant de
  // l'enregistrer.
  const [draft, setDraft] = useState(settings)
  const [status, setStatus] = useState<'saved' | 'error' | null>(null)
  const change = (values: Partial<typeof settings>) => {
    setDraft(current => ({ ...current, ...values }))
    setStatus(null)
  }
  const example = (value: number, describe: (value: number) => string) =>
    Number.isInteger(value) && value >= 0 ? describe(value) : 'Entrez un nombre'

  const save = async () => {
    const ok = await saveBookingSettings({
      minBookingNoticeHours: draft.minBookingNoticeHours,
      bookingHorizonMonths: draft.bookingHorizonMonths,
      slotIntervalMinutes: draft.slotIntervalMinutes,
      lateRequestsEnabled: draft.lateRequestsEnabled,
      lateRequestFloorHours: draft.lateRequestFloorHours,
    })
    setStatus(ok ? 'saved' : 'error')
    if (ok) router.refresh()
  }

  return (
    <AdminPage>
      <AdminPageHeader
        backHref="/admin/settings"
        backLabel="Réglages"
        title="Règles de réservation"
        description="Elles valent pour les réservations sur le site. Vous pouvez toujours ajouter un rendez-vous quand vous voulez."
      />

      <form action={save}>
        <div className="mt-7 space-y-8">
          <NumberField
            id="booking-notice"
            label="Réserver au plus tard"
            unit={
              draft.minBookingNoticeHours > 1 ? 'heures avant' : 'heure avant'
            }
            min={0}
            max={720}
            value={draft.minBookingNoticeHours}
            onChange={minBookingNoticeHours =>
              change({ minBookingNoticeHours })
            }
            help={example(draft.minBookingNoticeHours, describeBookingNotice)}
          />
          <NumberField
            id="booking-horizon"
            label="Réserver au plus tôt"
            unit="mois avant"
            min={1}
            max={12}
            value={draft.bookingHorizonMonths}
            onChange={bookingHorizonMonths => change({ bookingHorizonMonths })}
            help={example(draft.bookingHorizonMonths, describeBookingHorizon)}
          />
          <FormField
            controlId="slot-interval"
            label="Heures proposées"
            help={describeSlotInterval(draft.slotIntervalMinutes)}
            helpId="slot-interval-help"
          >
            <select
              id="slot-interval"
              value={draft.slotIntervalMinutes}
              onChange={event =>
                change({ slotIntervalMinutes: Number(event.target.value) })
              }
              aria-describedby="slot-interval-help"
              className={`${formControlClass} sm:max-w-xs`}
            >
              {SLOT_INTERVAL_OPTIONS.map(minutes => (
                <option key={minutes} value={minutes}>
                  {formatSlotIntervalLabel(minutes)}
                </option>
              ))}
            </select>
          </FormField>
        </div>

        <FormSection title="Dernière minute">
          <CheckRow
            checked={draft.lateRequestsEnabled}
            onChange={event =>
              change({ lateRequestsEnabled: event.target.checked })
            }
            label="Accepter les demandes de dernière minute"
            help={describeLateRequests(
              draft.lateRequestsEnabled,
              draft.minBookingNoticeHours || 0,
              draft.lateRequestFloorHours || 0,
            )}
            helpId="late-requests-help"
          />
          {draft.lateRequestsEnabled ? (
            <NumberField
              id="late-request-floor"
              label="Demander au plus tard"
              unit={
                draft.lateRequestFloorHours > 1 ? 'heures avant' : 'heure avant'
              }
              min={0}
              max={240}
              value={draft.lateRequestFloorHours}
              onChange={lateRequestFloorHours =>
                change({ lateRequestFloorHours })
              }
              help={example(
                draft.lateRequestFloorHours,
                describeLateRequestFloor,
              )}
            />
          ) : null}
        </FormSection>

        <SaveBar>
          {status === 'saved' ? (
            <Notice tone="success" className="mb-3">
              Les règles sont enregistrées
            </Notice>
          ) : status === 'error' ? (
            <ErrorNote>
              Rien n’a été enregistré. Vérifiez que « au plus tard » reste plus
              court que « au plus tôt », puis réessayez.
            </ErrorNote>
          ) : null}
          <SubmitButton
            size="lg"
            pendingLabel="Un instant…"
            className="w-full sm:w-auto"
          >
            Enregistrer
          </SubmitButton>
        </SaveBar>
      </form>
    </AdminPage>
  )
}

export default BookingSettingsScreen
