import { useState, useTransition } from 'react'
import { ErrorNote } from '@/components/reservation/wizard-parts'
import { Button } from '@/components/ui/button'
import { ConfirmDialog } from '@/components/ui/confirm-dialog'
import { withdrawLateRequest } from '@/lib/actions/late-requests'
import { useRefresh } from '@/lib/api/refresh'
import { contact } from '@/lib/constants/contact'
import { capitalizeFirst } from '@/lib/utils/format'

interface PendingRequestCardProps {
  requestId: string
  serviceLabel: string
  dateLabel: string
  priceLabel: string
  onChanged: (message: string) => void
  onFailed: (message: string) => void
}

/**
 * Une demande en attente. Elle ne ressemble pas à un rendez-vous : bord en
 * pointillés, mention explicite, et une seule action possible, la retirer.
 */
export const PendingRequestCard = ({
  requestId,
  serviceLabel,
  dateLabel,
  priceLabel,
  onChanged,
  onFailed,
}: Readonly<PendingRequestCardProps>) => {
  const router = useRefresh()
  const [pending, startTransition] = useTransition()
  const [error, setError] = useState<string | null>(null)

  const withdraw = () => {
    startTransition(async () => {
      setError(null)
      const result = await withdrawLateRequest(requestId)
      if (result.ok) onChanged(result.message)
      else {
        setError(result.message)
        onFailed(result.message)
      }
      router.refresh()
    })
  }

  return (
    <article className="rounded-xl border-2 border-dashed border-brand-line p-5 sm:p-7">
      <p className="font-medium text-primary">Arzu n’a pas encore répondu</p>
      <h3 className="mt-1 font-heading text-2xl leading-snug text-balance">
        {capitalizeFirst(dateLabel)}
      </h3>
      <p className="mt-2 text-lg">{serviceLabel}</p>
      <p className="text-muted-foreground">{priceLabel}</p>
      <p className="mt-4 leading-relaxed">
        Ce n’est pas encore un rendez-vous. Vous recevrez sa réponse par e-mail.
      </p>
      {error ? <ErrorNote>{error}</ErrorNote> : null}
      <div className="mt-4 flex flex-wrap gap-2">
        <ConfirmDialog
          key={error}
          title="Retirer cette demande ?"
          description={`${capitalizeFirst(dateLabel)}, ${serviceLabel}. Vous pourrez en faire une autre quand vous voulez.`}
          confirmLabel="Oui, la retirer"
          cancelLabel="Non, la garder"
          pending={pending}
          onConfirm={withdraw}
          trigger={
            <Button
              type="button"
              variant="outline"
              size="lg"
              disabled={pending}
            >
              Retirer ma demande
            </Button>
          }
        />
        <Button asChild variant="outline" size="lg">
          <a href={`tel:${contact.phoneRaw}`}>Appeler Arzu</a>
        </Button>
      </div>
    </article>
  )
}
