import { EmailResendButton } from '@/components/admin/email-resend-button'
import { Link } from '@/components/ui/link'
import { StatusBadge } from '@/components/ui/status-badge'
import {
  describeEmailError,
  describeEmailState,
  type EmailDelivery,
  isResendableKind,
} from '@/lib/admin/emails'
import { formatShortMoment } from '@/lib/reservation/time'

const linkClass =
  'underline decoration-primary/35 underline-offset-5 hover:decoration-primary'

/**
 * Un e-mail : quoi, à qui, quand, et ce qu'il en est. Sur la fiche d'un client
 * ou d'un rendez-vous, ce que la page dit déjà n'est pas répété.
 */
export const EmailRow = ({
  delivery,
  on = 'list',
}: Readonly<{
  delivery: EmailDelivery
  on?: 'list' | 'customer' | 'appointment'
}>) => {
  const state = describeEmailState(delivery)
  const failed = delivery.status === 'FAILED' && !delivery.resent
  return (
    <li className="py-4">
      <div className="flex items-start justify-between gap-3">
        <div className="min-w-0">
          <p className="text-lg leading-snug font-medium wrap-anywhere">
            {delivery.subject}
          </p>
          <p className="mt-0.5 wrap-anywhere text-muted-foreground">
            {on === 'list' && delivery.customer ? (
              <>
                <Link
                  href={`/admin/customers/${delivery.customer.id}`}
                  className={linkClass}
                >
                  {delivery.customer.name}
                </Link>
                ,{' '}
              </>
            ) : null}
            {delivery.forInstitute ? 'Institut, ' : null}
            {delivery.recipient}
          </p>
          {on !== 'appointment' && delivery.appointmentId ? (
            <p className="wrap-anywhere text-muted-foreground">
              <Link
                href={`/admin/appointments/${delivery.appointmentId}`}
                className={linkClass}
              >
                {delivery.serviceLabel ?? 'Voir le rendez-vous'}
              </Link>
            </p>
          ) : null}
        </div>
        <div className="shrink-0 text-right">
          <StatusBadge variant={state.variant}>{state.label}</StatusBadge>
          <p className="mt-1 text-sm text-muted-foreground tabular-nums">
            {formatShortMoment(new Date(delivery.sentAt ?? delivery.createdAt))}
          </p>
        </div>
      </div>
      {delivery.status === 'SKIPPED' ? (
        <p className="mt-2 text-muted-foreground">
          Le rendez-vous a changé, ou les coordonnées ont été effacées, avant
          l’envoi.
        </p>
      ) : null}
      {delivery.error && !delivery.resent ? (
        <>
          <p className="mt-2 leading-relaxed text-destructive">
            {describeEmailError(delivery.error)}
          </p>
          <details className="text-sm text-muted-foreground">
            <summary className="min-h-11 cursor-pointer content-center">
              Message pour Noé
            </summary>
            <p className="font-mono wrap-anywhere">{delivery.error}</p>
          </details>
        </>
      ) : null}
      {failed && isResendableKind(delivery.kind) && delivery.appointmentId ? (
        <EmailResendButton deliveryId={delivery.id} />
      ) : null}
    </li>
  )
}
