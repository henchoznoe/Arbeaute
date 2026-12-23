import { RotateCcw, Trash2, UserX } from 'lucide-react'
import { useState, useTransition } from 'react'
import { actionRowClass, Notice } from '@/components/admin/admin-page'
import { VisitScopeChoice } from '@/components/admin/visit-scope-choice'
import { AppToast } from '@/components/ui/app-toast'
import { ConfirmDialog } from '@/components/ui/confirm-dialog'
import { changeAdminAppointmentStatus } from '@/lib/actions/admin'
import { cancelAdminAppointment } from '@/lib/actions/admin-agenda'
import type { AppointmentStatus, VisitScope } from '@/lib/admin/types'
import { useRefresh } from '@/lib/api/refresh'
import { formatSlotTime } from '@/lib/reservation/time'
import { enumerate } from '@/lib/utils/format'

interface VisitService {
  id: string
  serviceLabel: string
  startsAt: string
}

const nameServices = (services: VisitService[]) =>
  enumerate(
    services.map(
      service =>
        `${service.serviceLabel} à ${formatSlotTime(new Date(service.startsAt))}`,
    ),
  )

/** Noter une absence, annuler, ou revenir en arrière : trois lignes de la fiche. */
export const AppointmentStatusActions = ({
  appointmentId,
  status,
  startsAt,
  visitServices,
  hasEmail,
}: Readonly<{
  appointmentId: string
  status: AppointmentStatus
  startsAt: Date
  /** Les soins confirmés de la visite, par heure, celui-ci compris. */
  visitServices: VisitService[]
  hasEmail: boolean
}>) => {
  const router = useRefresh()
  const [pending, startTransition] = useTransition()
  const [error, setError] = useState<string | null>(null)
  const [confirmation, setConfirmation] = useState<string | null>(null)
  const isFuture = startsAt.getTime() > Date.now()
  const several = visitServices.length > 1
  const [chosenScope, setScope] = useState<VisitScope>('visit')
  const scope = several ? chosenScope : undefined
  // Chaque dialogue s'ouvre sur toute la visite, quoi qu'on ait coché avant.
  const resetScope = () => setScope('visit')
  const touched = visitServices.filter(
    service => scope === 'visit' || service.id === appointmentId,
  )
  const kept = visitServices.filter(service => !touched.includes(service))
  const keptSentence = kept.length
    ? ` Rien ne change pour : ${nameServices(kept)}.`
    : ''
  const upcoming = touched.some(
    service => Date.parse(service.startsAt) > Date.now(),
  )
  const scopeChoice = (name: string, legend: string) =>
    several ? (
      <div className="mt-4">
        <VisitScopeChoice
          legend={legend}
          name={name}
          scope={chosenScope}
          onChange={setScope}
          disabled={pending}
        />
      </div>
    ) : null

  const run = (
    change: () => Promise<{ ok: boolean; message: string }>,
    confirmed?: string,
  ) => {
    startTransition(async () => {
      setError(null)
      const result = await change()
      if (result.ok) {
        setConfirmation(confirmed ?? result.message)
        router.refresh()
      } else setError(result.message)
    })
  }

  return (
    <>
      {status === 'CONFIRMED' ? (
        <>
          <li>
            <ConfirmDialog
              title="La personne n’est pas venue ?"
              description={
                several
                  ? `L’absence sera notée pour : ${nameServices(touched)}. ${upcoming ? 'Les heures encore à venir redeviennent libres.' : 'Une absence ne compte pas dans vos montants.'}${keptSentence} Aucun e-mail ne part.`
                  : isFuture
                    ? 'Ce rendez-vous n’a pas encore eu lieu. Si vous notez l’absence maintenant, l’heure redevient libre.'
                    : 'Le rendez-vous reste dans la fiche du client comme absence, et ne compte pas dans vos montants.'
              }
              confirmLabel="Oui, noter l’absence"
              cancelLabel="Non, ne rien changer"
              onConfirm={() =>
                run(
                  () =>
                    changeAdminAppointmentStatus({
                      appointmentId,
                      targetStatus: 'NO_SHOW',
                      scope,
                    }),
                  'L’absence est notée',
                )
              }
              pending={pending}
              trigger={
                <button
                  type="button"
                  disabled={pending}
                  onClick={resetScope}
                  className={actionRowClass}
                >
                  <UserX aria-hidden="true" />
                  <span className="group-hover:underline">
                    Noter une absence
                  </span>
                </button>
              }
            >
              {scopeChoice('absence', 'Noter l’absence pour')}
            </ConfirmDialog>
          </li>
          <li>
            <ConfirmDialog
              title={
                several ? 'Que faut-il annuler ?' : 'Annuler ce rendez-vous ?'
              }
              description={
                several
                  ? `${touched.length > 1 ? 'Seront annulés' : 'Sera annulé'} : ${nameServices(touched)}. ${touched.length > 1 ? 'Les heures redeviennent libres' : 'L’heure redevient libre'} tout de suite.${keptSentence} ${hasEmail ? 'La personne est prévenue par un seul e-mail.' : 'Aucun e-mail ne partira : prévenez la personne par téléphone.'}`
                  : 'L’heure redevient libre tout de suite. La personne est prévenue par e-mail.'
              }
              confirmLabel={
                scope === 'visit'
                  ? 'Annuler la visite'
                  : scope === 'service'
                    ? 'Annuler ce soin'
                    : 'Oui, annuler ce rendez-vous'
              }
              cancelLabel={several ? 'Ne rien annuler' : 'Non, le garder'}
              onConfirm={() =>
                run(() => cancelAdminAppointment(appointmentId, scope))
              }
              pending={pending}
              trigger={
                <button
                  type="button"
                  disabled={pending}
                  onClick={resetScope}
                  className={`${actionRowClass} text-destructive [&_svg]:text-destructive`}
                >
                  <Trash2 aria-hidden="true" />
                  <span className="group-hover:underline">
                    Annuler le rendez-vous
                  </span>
                </button>
              }
            >
              {scopeChoice('annulation', 'Annuler')}
            </ConfirmDialog>
          </li>
        </>
      ) : (
        <li>
          <ConfirmDialog
            title="Rétablir ce rendez-vous ?"
            description="Il revient dans l’agenda à la même heure, si elle est encore libre."
            confirmLabel="Oui, le rétablir"
            cancelLabel="Non, ne rien changer"
            confirmVariant="default"
            onConfirm={() =>
              run(
                () =>
                  changeAdminAppointmentStatus({
                    appointmentId,
                    targetStatus: 'CONFIRMED',
                  }),
                'Le rendez-vous est rétabli',
              )
            }
            pending={pending}
            trigger={
              <button
                type="button"
                disabled={pending}
                className={actionRowClass}
              >
                <RotateCcw aria-hidden="true" />
                <span className="group-hover:underline">
                  Rétablir le rendez-vous
                </span>
              </button>
            }
          />
        </li>
      )}
      {error ? (
        <li className="py-3">
          <Notice tone="danger">{error}</Notice>
        </li>
      ) : null}
      <AppToast
        open={confirmation !== null}
        onOpenChange={open => {
          if (!open) setConfirmation(null)
        }}
        title={confirmation ?? ''}
      />
    </>
  )
}
