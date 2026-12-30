import { useState, useTransition } from 'react'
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
  answerByLabel: string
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
  answerByLabel,
  onChanged,
  onFailed,
}: Readonly<PendingRequestCardProps>) => {
  const router = useRefresh()
  const [pending, startTransition] = useTransition()
  // Referme le dialogue après un refus : le message est en haut de page.
  const [refusals, setRefusals] = useState(0)

  const withdraw = () => {
    startTransition(async () => {
      const result = await withdrawLateRequest(requestId)
      if (result.ok) onChanged(result.message)
      else {
        setRefusals(count => count + 1)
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
        Si elle n’a pas pu répondre à {answerByLabel}, votre demande sera close
        et vous recevrez aussi un e-mail.
      </p>
      <div className="mt-4 flex flex-wrap gap-2">
        <ConfirmDialog
          key={refusals}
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
