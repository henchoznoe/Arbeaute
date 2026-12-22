import { useState, useTransition } from 'react'
import { ErrorNote } from '@/components/reservation/wizard-parts'
import { AppToast } from '@/components/ui/app-toast'
import { Button } from '@/components/ui/button'
import { ConfirmDialog } from '@/components/ui/confirm-dialog'
import { FormField, formControlClass } from '@/components/ui/form-field'
import {
  acceptLateRequest,
  declineLateRequest,
} from '@/lib/actions/admin-agenda'
import { useRefresh } from '@/lib/api/refresh'

/** Les deux réponses possibles à une demande, chacune relue avant de partir. */
export const LateRequestActions = ({
  requestId,
  momentLabel,
  customerLabel,
}: Readonly<{
  requestId: string
  momentLabel: string
  customerLabel: string
}>) => {
  const router = useRefresh()
  const [pending, startTransition] = useTransition()
  const [error, setError] = useState<string | null>(null)
  const [confirmation, setConfirmation] = useState<string | null>(null)
  const [declineReason, setDeclineReason] = useState('')

  const decide = (decision: 'accept' | 'decline') => {
    startTransition(async () => {
      setError(null)
      const result =
        decision === 'accept'
          ? await acceptLateRequest({ requestId })
          : await declineLateRequest({ requestId, declineReason })
      if (result.ok) {
        setConfirmation(result.message)
        router.refresh()
      } else setError(result.message)
    })
  }

  return (
    <>
      <div className="mt-5 grid grid-cols-2 gap-2 sm:flex">
        <ConfirmDialog
          title="Accepter cette demande ?"
          description={`${customerLabel} aura son rendez-vous ${momentLabel} et recevra la confirmation par e-mail.`}
          confirmLabel="Oui, accepter"
          cancelLabel="Pas maintenant"
          confirmVariant="default"
          pending={pending}
          onConfirm={() => decide('accept')}
          trigger={
            <Button type="button" size="lg" disabled={pending}>
              Accepter
            </Button>
          }
        />
        <ConfirmDialog
          title="Refuser cette demande ?"
          description={`${customerLabel} recevra un e-mail qui propose de choisir une autre heure.`}
          confirmLabel="Oui, refuser"
          cancelLabel="Pas maintenant"
          pending={pending}
          onConfirm={() => decide('decline')}
          trigger={
            <Button
              type="button"
              size="lg"
              variant="outline"
              disabled={pending}
            >
              Refuser
            </Button>
          }
        >
          <FormField
            controlId={`decline-reason-${requestId}`}
            label="Ajouter un mot"
            optional
            help="Par exemple : « Jeudi matin, je suis libre »"
            className="mt-5"
          >
            <textarea
              id={`decline-reason-${requestId}`}
              value={declineReason}
              onChange={event => setDeclineReason(event.target.value)}
              rows={2}
              maxLength={500}
              className={`${formControlClass} py-3`}
            />
          </FormField>
        </ConfirmDialog>
      </div>
      {error ? <ErrorNote>{error}</ErrorNote> : null}
      <AppToast
        open={Boolean(confirmation)}
        onOpenChange={open => !open && setConfirmation(null)}
        title="Votre réponse est enregistrée"
        description={confirmation ?? undefined}
      />
    </>
  )
}
