import { EmailResendButton } from '@/components/admin/email-resend-button'
import {
  describeEmailError,
  type EmailDelivery,
  emailKindLabels,
  emailStatusLabels,
  isResendableKind,
} from '@/lib/admin/emails'
import { formatShortMoment } from '@/lib/reservation/time'
import { cn } from '@/lib/utils/cn'

/** Les e-mails d'un rendez-vous, avec de quoi renvoyer ceux qui ne sont pas partis. */
export const AppointmentEmailStatus = ({
  deliveries,
}: Readonly<{ deliveries: EmailDelivery[] }>) =>
  deliveries.length ? (
    <ul className="divide-y pb-3 pl-8">
      {deliveries.map(delivery => (
        <li key={delivery.id} className="py-3">
          <p className="font-medium">{emailKindLabels[delivery.kind]}</p>
          <p className="text-muted-foreground wrap-anywhere">
            <span
              className={cn(
                delivery.status === 'FAILED' && 'font-medium text-destructive',
              )}
            >
              {emailStatusLabels[delivery.status]}
            </span>{' '}
            le {formatShortMoment(new Date(delivery.createdAt))}, à{' '}
            {delivery.recipient}
          </p>
          {delivery.status === 'FAILED' ? (
            <>
              <p className="mt-1 leading-relaxed">
                {describeEmailError(delivery.error)}
              </p>
              {isResendableKind(delivery.kind) ? (
                <div className="mt-3">
                  <EmailResendButton deliveryId={delivery.id} />
                </div>
              ) : null}
            </>
          ) : null}
        </li>
      ))}
    </ul>
  ) : (
    <p className="pb-4 pl-8 text-muted-foreground">Aucun e-mail envoyé</p>
  )
