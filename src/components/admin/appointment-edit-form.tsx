import { useState, useTransition } from 'react'
import { Notice } from '@/components/admin/admin-page'
import {
  CommentField,
  DateTimeFields,
  PersonFields,
  readPerson,
} from '@/components/admin/appointment-fields'
import {
  type AppointmentOverride,
  AppointmentWarning,
} from '@/components/admin/appointment-warning'
import {
  type AdminServiceOption,
  ServicePicker,
} from '@/components/admin/service-picker'
import {
  ErrorNote,
  ReviewList,
  ReviewRow,
} from '@/components/reservation/wizard-parts'
import { AppToast } from '@/components/ui/app-toast'
import { Button } from '@/components/ui/button'
import { saveAdminAppointment } from '@/lib/actions/admin-agenda'
import { useRefresh } from '@/lib/api/refresh'
import { formatServiceLabel } from '@/lib/reservation/service-label'

/**
 * Corriger un rendez-vous existant : un nom mal écrit, un soin ajouté sur
 * place, une heure hors ouverture. Pour simplement changer d'heure,
 * « Déplacer » montre les heures libres.
 */
export const AppointmentEditForm = ({
  appointment,
  services,
  inVisit,
}: Readonly<{
  appointment: {
    id: string
    serviceId: string
    serviceLabel: string
    date: string
    time: string
    firstName: string
    lastName: string
    email: string
    phone: string
    comment: string
  }
  services: AdminServiceOption[]
  /** D'autres soins confirmés suivent ou précèdent celui-ci. */
  inVisit: boolean
}>) => {
  const router = useRefresh()
  const [serviceId, setServiceId] = useState(appointment.serviceId)
  const [choosingService, setChoosingService] = useState(false)
  const [comment, setComment] = useState(appointment.comment)
  const [override, setOverride] = useState<AppointmentOverride | null>(null)
  const [submitted, setSubmitted] = useState<FormData | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [saved, setSaved] = useState<string | null>(null)
  const [pending, startTransition] = useTransition()
  const service = services.find(candidate => candidate.id === serviceId)

  const save = (formData: FormData, accepted?: AppointmentOverride) => {
    setError(null)
    setSubmitted(formData)
    startTransition(async () => {
      const result = await saveAdminAppointment({
        appointmentId: appointment.id,
        serviceId,
        date: String(formData.get('date') ?? ''),
        time: String(formData.get('time') ?? ''),
        ...readPerson(formData),
        comment,
        acknowledgeOutsideHours: accepted?.outsideHours,
        acknowledgeOverlap: accepted?.overlap,
      })
      if (result.ok) {
        setOverride(null)
        setSaved(result.message)
        router.refresh()
      } else if (
        result.needsOutsideHoursConfirmation ||
        result.needsOverlapConfirmation
      )
        setOverride({
          message: result.message,
          outsideHours: Boolean(
            result.needsOutsideHoursConfirmation || accepted?.outsideHours,
          ),
          overlap: Boolean(
            result.needsOverlapConfirmation || accepted?.overlap,
          ),
        })
      else setError(result.message)
    })
  }

  return (
    <form
      onSubmit={event => {
        event.preventDefault()
        save(new FormData(event.currentTarget))
      }}
      onChange={() => setOverride(null)}
      className="space-y-6 pt-2 pb-6"
    >
      {inVisit ? (
        <Notice>
          Les coordonnées changent pour tous les soins de la visite ; changer la
          date ou l’heure ici fait sortir ce soin de la visite.
        </Notice>
      ) : null}
      {choosingService ? (
        <ServicePicker
          services={services}
          onSelect={selected => {
            setServiceId(selected)
            setChoosingService(false)
            setOverride(null)
          }}
        />
      ) : (
        <ReviewList>
          <ReviewRow label="Soin" onEdit={() => setChoosingService(true)}>
            {service
              ? formatServiceLabel(service.name, service.category?.name)
              : appointment.serviceLabel}
          </ReviewRow>
        </ReviewList>
      )}
      <DateTimeFields date={appointment.date} time={appointment.time} />
      <PersonFields person={appointment} />
      <CommentField value={comment} onChange={setComment} />
      {error ? <ErrorNote>{error}</ErrorNote> : null}
      {override && submitted ? (
        <AppointmentWarning
          override={override}
          pending={pending}
          onChangeTime={() => {
            setOverride(null)
            document.getElementById('appointment-time')?.focus()
          }}
          onConfirm={() => save(submitted, override)}
        />
      ) : (
        <Button
          type="submit"
          size="lg"
          disabled={pending || choosingService}
          className="w-full sm:w-auto"
        >
          {pending ? 'Un instant…' : 'Enregistrer les corrections'}
        </Button>
      )}
      <AppToast
        open={saved !== null}
        onOpenChange={open => {
          if (!open) setSaved(null)
        }}
        title="C’est enregistré"
        description={saved ?? undefined}
      />
    </form>
  )
}
