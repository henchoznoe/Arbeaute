import { useState, useTransition } from 'react'
import { useNavigate } from 'react-router'
import { CheckRow } from '@/components/admin/admin-page'
import { ErrorNote } from '@/components/reservation/wizard-parts'
import { Button } from '@/components/ui/button'
import { FormField, formControlClass } from '@/components/ui/form-field'
import { createAvailabilityException } from '@/lib/actions/admin-agenda'
import { addMinutesToTime } from '@/lib/admin/agenda-timeline'

const refusals: Record<string, string> = {
  'invalid-exception': 'L’heure de fin doit venir après l’heure de début.',
  'already-closed': 'C’est déjà fermé à ce moment.',
  failed: 'L’enregistrement n’a pas abouti. Réessayez dans un instant.',
}

/** Bloquer un moment depuis l'agenda : une pause, un rendez-vous privé. */
export const PauseForm = ({
  date,
  time,
  onCancel,
}: Readonly<{
  date: string
  /** L'heure touchée dans l'agenda. */
  time: string | null
  onCancel: () => void
}>) => {
  const navigate = useNavigate()
  const [allDay, setAllDay] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [pending, startTransition] = useTransition()
  const start = time ?? '12:00'

  return (
    <form
      onSubmit={event => {
        event.preventDefault()
        const formData = new FormData(event.currentTarget)
        formData.set('type', 'UNAVAILABLE')
        formData.set('shortcut', allDay ? 'ALL_DAY' : 'CUSTOM')
        setError(null)
        startTransition(async () => {
          const result = await createAvailabilityException(formData)
          if (result.ok) navigate(`/admin?date=${formData.get('date')}`)
          else
            setError(
              refusals[result.error ?? ''] ??
                'La connexion a été interrompue. Vérifiez le réseau, puis réessayez.',
            )
        })
      }}
      className="mt-7 space-y-5"
    >
      <FormField controlId="pause-date" label="Date">
        <input
          id="pause-date"
          name="date"
          type="date"
          required
          defaultValue={date}
          className={formControlClass}
        />
      </FormField>
      <CheckRow
        label="Toute la journée"
        checked={allDay}
        onChange={event => setAllDay(event.target.checked)}
      />
      {allDay ? null : (
        <div className="grid grid-cols-2 gap-4">
          <FormField controlId="pause-start" label="De">
            <input
              id="pause-start"
              name="startTime"
              type="time"
              step={900}
              required
              defaultValue={start}
              className={formControlClass}
            />
          </FormField>
          <FormField controlId="pause-end" label="À">
            <input
              id="pause-end"
              name="endTime"
              type="time"
              step={900}
              required
              defaultValue={addMinutesToTime(start, 60)}
              className={formControlClass}
            />
          </FormField>
        </div>
      )}
      <FormField
        controlId="pause-label"
        label="Raison"
        optional
        help="Pour vous, elle n’apparaît pas sur le site"
      >
        <input
          id="pause-label"
          name="label"
          maxLength={120}
          defaultValue="Pause"
          className={formControlClass}
        />
      </FormField>
      <p className="leading-relaxed text-muted-foreground">
        Personne ne pourra réserver à ce moment. Les rendez-vous déjà pris ne
        bougent pas.
      </p>
      {error ? <ErrorNote>{error}</ErrorNote> : null}
      <div className="flex flex-col gap-2 sm:flex-row">
        <Button type="submit" size="lg" disabled={pending}>
          {pending ? 'Un instant…' : 'Bloquer ce moment'}
        </Button>
        <Button type="button" size="lg" variant="outline" onClick={onCancel}>
          Ajouter plutôt un rendez-vous
        </Button>
      </div>
    </form>
  )
}
