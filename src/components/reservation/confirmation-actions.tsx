import { useState } from 'react'
import { Button } from '@/components/ui/button'
import {
  createAppointmentDetails,
  createGoogleCalendarUrl,
} from '@/lib/reservation/confirmation'
import { openCalendar } from './calendar-download'

interface ConfirmationActionsProps {
  appointment: {
    serviceLabel: string
    dateLabel: string
    startsAt: string
    endsAt: string
    calendar: string
  }
}

const linkClass =
  'inline-flex min-h-11 items-center text-muted-foreground underline underline-offset-4 hover:text-foreground'

const copyText = async (value: string): Promise<void> => {
  if (navigator.clipboard?.writeText) {
    try {
      await navigator.clipboard.writeText(value)
      return
    } catch {
      // Certains navigateurs exposent l'API sans autoriser son utilisation.
    }
  }

  const textarea = document.createElement('textarea')
  textarea.value = value
  textarea.style.position = 'fixed'
  textarea.style.opacity = '0'
  document.body.append(textarea)
  textarea.select()
  const copied = document.execCommand('copy')
  textarea.remove()
  if (!copied) throw new Error('Copy unavailable')
}

export const ConfirmationActions = ({
  appointment,
}: Readonly<ConfirmationActionsProps>) => {
  const [feedback, setFeedback] = useState<string | null>(null)
  const details = createAppointmentDetails(appointment)
  const googleCalendarUrl = createGoogleCalendarUrl(appointment)

  const addToCalendar = async () => {
    setFeedback(null)
    const result = await openCalendar(
      appointment.calendar,
      'rendez-vous-arbeaute.ics',
    )
    if (result === 'SHARED')
      setFeedback('Le calendrier a été transmis à l’application choisie.')
    else if (result === 'DOWNLOADED')
      setFeedback(
        'Le fichier calendrier a été téléchargé. Ouvrez-le depuis vos téléchargements, puis choisissez Calendrier, Outlook ou une autre application compatible.',
      )
  }

  const copyDetails = async () => {
    try {
      await copyText(details)
      setFeedback('Les détails du rendez-vous sont copiés.')
    } catch {
      setFeedback(
        'La copie automatique est indisponible. Faites une capture de cet écran ou utilisez « Enregistrer en PDF ».',
      )
    }
  }

  const printAppointment = () => {
    try {
      if (typeof window.print === 'function') {
        window.print()
        return
      }
    } catch {
      // Le message ci-dessous guide vers le menu du navigateur.
    }
    setFeedback(
      'Ouvrez le menu de votre navigateur, puis choisissez « Imprimer » ou « Partager » et « Enregistrer en PDF ».',
    )
  }

  return (
    <div className="mt-7" data-no-print>
      <h3 className="text-lg font-medium">Ajouter à mon agenda</h3>
      <div className="mt-3 flex flex-col gap-2 sm:flex-row">
        <Button asChild size="lg">
          <a href={googleCalendarUrl} target="_blank" rel="noopener noreferrer">
            Google Agenda
          </a>
        </Button>
        <Button
          type="button"
          variant="outline"
          size="lg"
          onClick={addToCalendar}
        >
          Apple, Outlook ou autre
        </Button>
      </div>
      <div className="mt-2 flex flex-wrap gap-x-6">
        <button type="button" onClick={copyDetails} className={linkClass}>
          Copier les détails
        </button>
        <button type="button" onClick={printAppointment} className={linkClass}>
          Enregistrer en PDF
        </button>
      </div>
      {feedback ? (
        <p className="mt-2 leading-relaxed text-muted-foreground" role="status">
          {feedback}
        </p>
      ) : null}
    </div>
  )
}
