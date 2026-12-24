import { useState, useTransition } from 'react'
import { useLoaderData, useNavigate } from 'react-router'
import {
  AdminPage,
  AdminPageHeader,
  AdminSection,
  CheckRow,
  Notice,
} from '@/components/admin/admin-page'
import { CustomerCallButton } from '@/components/admin/customer-call-button'
import { Button } from '@/components/ui/button'
import { ConfirmDialog } from '@/components/ui/confirm-dialog'
import { EmptyState } from '@/components/ui/empty-state'
import { FormField, formControlClass } from '@/components/ui/form-field'
import { Link } from '@/components/ui/link'
import {
  type DayMessageResult,
  sendDayMessage,
} from '@/lib/actions/admin-agenda'
import { formatCalendarDayTitle } from '@/lib/reservation/calendar-view'
import { formatSlotTime, isDateKey } from '@/lib/reservation/time'
import type { DayResponse } from '@/pages/admin/day'

const DayForm = ({
  data,
  onDone,
}: Readonly<{
  data: DayResponse
  onDone: (result: DayMessageResult) => void
}>) => {
  const { date, visits, emailsEnabled } = data
  const [left, setLeft] = useState<ReadonlySet<string>>(new Set())
  const [cancels, setCancels] = useState(true)
  const [closeDay, setCloseDay] = useState(true)
  const [message, setMessage] = useState('')
  const [error, setError] = useState<string | null>(null)
  const [pending, startTransition] = useTransition()
  const chosen = visits.filter(visit => !left.has(visit.id))
  const count = chosen.length
  const unreachable = chosen.filter(
    visit => !visit.hasEmail || !emailsEnabled,
  ).length

  const submit = () =>
    startTransition(async () => {
      const result = await sendDayMessage({
        date,
        action: cancels ? 'cancel' : 'write',
        appointmentIds: chosen.map(visit => visit.id),
        message,
        closeDay: cancels && closeDay,
      })
      if (result.ok) onDone(result)
      else setError(result.message)
    })

  const title = cancels
    ? count === 1
      ? 'Annuler ce rendez-vous ?'
      : `Annuler ces ${count} rendez-vous ?`
    : count === 1
      ? 'Envoyer ce message à une personne ?'
      : `Envoyer ce message à ${count} personnes ?`
  const description = [
    cancels
      ? 'Chaque personne reçoit un e-mail d’annulation, avec votre message s’il y en a un.'
      : 'Les rendez-vous ne changent pas.',
    cancels && closeDay && 'La journée sera fermée sur le site.',
    unreachable > 0 &&
      `${unreachable === 1 ? 'Une personne n’a' : `${unreachable} personnes n’ont`} pas d’e-mail : leur numéro s’affichera ensuite.`,
  ]
    .filter(Boolean)
    .join(' ')

  return (
    <>
      <AdminSection title="Que faut-il faire ?" className="mt-8">
        <fieldset disabled={pending}>
          <legend className="sr-only">Que faut-il faire ?</legend>
          <CheckRow
            type="radio"
            name="day-action"
            label="Annuler et prévenir"
            help="Par exemple si vous êtes malade"
            checked={cancels}
            onChange={() => setCancels(true)}
          />
          <CheckRow
            type="radio"
            name="day-action"
            label="Écrire, sans rien annuler"
            help="Par exemple pour un retard ou une porte fermée"
            checked={!cancels}
            onChange={() => setCancels(false)}
          />
        </fieldset>
      </AdminSection>

      <AdminSection title="Pour qui ?">
        <ul className="divide-y border-y">
          {visits.map(visit => (
            <li key={visit.id}>
              <CheckRow
                label={`${formatSlotTime(new Date(visit.startsAt))} ${visit.name}`}
                help={
                  visit.serviceLabels.join(', ') +
                  (visit.hasEmail ? '' : ' · pas d’e-mail, à appeler')
                }
                checked={!left.has(visit.id)}
                disabled={pending}
                onChange={event => {
                  const next = new Set(left)
                  if (event.target.checked) next.delete(visit.id)
                  else next.add(visit.id)
                  setLeft(next)
                }}
              />
            </li>
          ))}
        </ul>
      </AdminSection>

      <FormField
        controlId="day-message"
        label="Votre message"
        optional={cancels}
        help={
          cancels
            ? 'Par exemple : je suis malade, je vous rappelle pour trouver une autre date'
            : undefined
        }
        className="mt-8"
      >
        <textarea
          id="day-message"
          rows={4}
          maxLength={500}
          value={message}
          onChange={event => setMessage(event.target.value)}
          className={`${formControlClass} py-3`}
        />
      </FormField>
      {cancels ? (
        <CheckRow
          label="Fermer aussi la journée"
          help="Sinon, les heures libérées peuvent être réservées en ligne tout de suite"
          checked={closeDay}
          disabled={pending}
          onChange={event => setCloseDay(event.target.checked)}
          className="mt-3"
        />
      ) : null}

      <ConfirmDialog
        title={title}
        description={description}
        confirmLabel={cancels ? 'Oui, annuler et prévenir' : 'Oui, envoyer'}
        cancelLabel="Non, revenir"
        confirmVariant={cancels ? 'destructive' : 'default'}
        pending={pending}
        onConfirm={submit}
        trigger={
          <Button
            type="button"
            size="lg"
            variant={cancels ? 'destructive' : 'default'}
            disabled={pending || !count || (!cancels && !message.trim())}
            onClick={() => setError(null)}
            className="mt-6 w-full sm:w-auto"
          >
            {cancels ? 'Annuler et prévenir' : 'Envoyer le message'}
          </Button>
        }
      >
        {error ? (
          <Notice tone="danger" className="mt-4">
            {error}
          </Notice>
        ) : null}
      </ConfirmDialog>
    </>
  )
}

const DayScreen = () => {
  const data = useLoaderData<DayResponse>()
  const navigate = useNavigate()
  const [result, setResult] = useState<DayMessageResult | null>(null)
  const day = formatCalendarDayTitle(data.date, true)
  const agenda = `/admin?date=${data.date}`

  if (result)
    return (
      <AdminPage>
        <AdminPageHeader
          backHref={agenda}
          backLabel="Agenda"
          title="C’est fait"
        />
        <Notice tone="success" className="mt-6">
          {result.message}
        </Notice>
        {result.toCall?.length ? (
          <AdminSection
            title="À appeler"
            description="Aucun e-mail n’est parti pour ces personnes"
          >
            <ul className="divide-y border-y">
              {result.toCall.map(person => (
                <li
                  key={`${person.name}-${person.phone}`}
                  className="flex flex-wrap items-center justify-between gap-3 py-4"
                >
                  <span className="text-lg font-medium">{person.name}</span>
                  <CustomerCallButton
                    phone={person.phone}
                    customerName={person.name}
                  />
                </li>
              ))}
            </ul>
          </AdminSection>
        ) : null}
        <Button asChild size="lg" className="mt-8 w-full sm:w-auto">
          <Link href={agenda}>Revenir à l’agenda</Link>
        </Button>
      </AdminPage>
    )

  return (
    <AdminPage>
      <AdminPageHeader
        backHref={agenda}
        backLabel="Agenda"
        title="Prévenir une journée"
        description="Tout le monde d’un coup, sans ouvrir chaque rendez-vous"
      />
      <FormField controlId="day-date" label="Quel jour ?" className="mt-6">
        <input
          key={data.date}
          id="day-date"
          type="date"
          min={data.today}
          defaultValue={data.date}
          onChange={event => {
            const { value } = event.target
            if (isDateKey(value) && value >= data.today)
              navigate(`?date=${value}`, {
                replace: true,
                preventScrollReset: true,
              })
          }}
          className={formControlClass}
        />
      </FormField>
      {data.visits.length ? (
        <DayForm key={data.date} data={data} onDone={setResult} />
      ) : (
        <EmptyState
          className="mt-8"
          title={`Personne à prévenir ${day}`}
          description="Aucun rendez-vous à venir ce jour-là."
        />
      )}
    </AdminPage>
  )
}

export default DayScreen
