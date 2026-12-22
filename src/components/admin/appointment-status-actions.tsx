import { RotateCcw, Trash2, UserX } from 'lucide-react'
import { useState, useTransition } from 'react'
import { actionRowClass, Notice } from '@/components/admin/admin-page'
import { AppToast } from '@/components/ui/app-toast'
import { ConfirmDialog } from '@/components/ui/confirm-dialog'
import { changeAdminAppointmentStatus } from '@/lib/actions/admin'
import { cancelAdminAppointment } from '@/lib/actions/admin-agenda'
import type { AppointmentStatus } from '@/lib/admin/types'
import { useRefresh } from '@/lib/api/refresh'

/** Noter une absence, annuler, ou revenir en arrière : trois lignes de la fiche. */
export const AppointmentStatusActions = ({
  appointmentId,
  status,
  startsAt,
}: Readonly<{
  appointmentId: string
  status: AppointmentStatus
  startsAt: Date
}>) => {
  const router = useRefresh()
  const [pending, startTransition] = useTransition()
  const [error, setError] = useState<string | null>(null)
  const [confirmation, setConfirmation] = useState<string | null>(null)
  const isFuture = startsAt.getTime() > Date.now()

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
                isFuture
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
                    }),
                  'L’absence est notée',
                )
              }
              pending={pending}
              trigger={
                <button
                  type="button"
                  disabled={pending}
                  className={actionRowClass}
                >
                  <UserX aria-hidden="true" />
                  <span className="group-hover:underline">
                    Noter une absence
                  </span>
                </button>
              }
            />
          </li>
          <li>
            <ConfirmDialog
              title="Annuler ce rendez-vous ?"
              description="L’heure redevient libre tout de suite. La personne est prévenue par e-mail."
              confirmLabel="Oui, annuler ce rendez-vous"
              cancelLabel="Non, le garder"
              onConfirm={() => run(() => cancelAdminAppointment(appointmentId))}
              pending={pending}
              trigger={
                <button
                  type="button"
                  disabled={pending}
                  className={`${actionRowClass} text-destructive [&_svg]:text-destructive`}
                >
                  <Trash2 aria-hidden="true" />
                  <span className="group-hover:underline">
                    Annuler le rendez-vous
                  </span>
                </button>
              }
            />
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
