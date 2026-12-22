import { useLoaderData } from 'react-router'
import {
  AdminPage,
  AdminPageHeader,
  AdminSection,
  Notice,
  rowListClass,
} from '@/components/admin/admin-page'
import { DisclosureRow } from '@/components/admin/disclosure-row'
import { EmailResendButton } from '@/components/admin/email-resend-button'
import { EmptyState } from '@/components/ui/empty-state'
import { StatusBadge } from '@/components/ui/status-badge'
import {
  describeEmailError,
  emailKindLabels,
  emailStatusLabels,
  emailStatusVariants,
  isResendableKind,
} from '@/lib/admin/emails'
import { formatShortMoment } from '@/lib/reservation/time'
import type { EmailsResponse } from '@/pages/admin/emails'

const sentByTheSite = [
  'La confirmation, dès qu’un rendez-vous est pris',
  'Le changement d’heure ou l’annulation',
  'Le rappel, la veille au matin',
  'La réponse à une demande de dernière minute',
  'Pour vous : chaque demande de dernière minute, et le bilan du dimanche soir',
]

const EmailsScreen = () => {
  const { deliveries, failedCount, usage, emailsEnabled } =
    useLoaderData<EmailsResponse>()
  // Ce qui n'est pas parti d'abord : c'est la seule ligne qui attend un geste.
  const ordered = [
    ...deliveries.filter(delivery => delivery.status === 'FAILED'),
    ...deliveries.filter(delivery => delivery.status !== 'FAILED'),
  ]

  return (
    <AdminPage>
      <AdminPageHeader
        backHref="/admin/settings"
        backLabel="Réglages"
        title="E-mails envoyés"
        description={`${usage.sentToday} aujourd’hui${usage.waiting > 0 ? `, ${usage.waiting} en attente` : ''}`}
      />

      {emailsEnabled ? null : (
        <Notice tone="warning" className="mt-5">
          L’envoi d’e-mails n’est pas activé. Les rendez-vous fonctionnent, mais
          personne ne reçoit de message.
        </Notice>
      )}
      {usage.sentToday >= usage.dailyLimit ? (
        <Notice tone="warning" className="mt-5">
          La limite de {usage.dailyLimit} e-mails par jour est atteinte. Les
          suivants partiront demain, les réservations continuent normalement.
        </Notice>
      ) : null}
      {failedCount > 0 ? (
        <Notice tone="danger" className="mt-5">
          {failedCount > 1
            ? `${failedCount} e-mails ne sont pas partis. Voici quoi faire pour chacun.`
            : 'Un e-mail n’est pas parti. Voici quoi faire.'}
        </Notice>
      ) : null}

      {deliveries.length ? (
        <ul className={`mt-6 ${rowListClass}`}>
          {ordered.map(delivery => (
            <li key={delivery.id} className="py-4">
              <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                  <p className="text-lg leading-snug font-medium">
                    {emailKindLabels[delivery.kind]}
                  </p>
                  <p className="wrap-anywhere text-muted-foreground">
                    {delivery.recipient},{' '}
                    {formatShortMoment(new Date(delivery.createdAt))}
                  </p>
                </div>
                {delivery.status === 'SENT' ? null : (
                  <StatusBadge variant={emailStatusVariants[delivery.status]}>
                    {emailStatusLabels[delivery.status]}
                  </StatusBadge>
                )}
              </div>
              {delivery.error ? (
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
              {delivery.status === 'FAILED' &&
              isResendableKind(delivery.kind) &&
              delivery.appointmentId ? (
                <EmailResendButton deliveryId={delivery.id} />
              ) : null}
            </li>
          ))}
        </ul>
      ) : (
        <EmptyState title="Aucun e-mail pour le moment" className="mt-6" />
      )}

      <AdminSection title="En savoir plus">
        <div className={rowListClass}>
          <DisclosureRow label="Ce que le site envoie tout seul">
            <ul className="list-disc space-y-1.5 pb-5 pl-5">
              {sentByTheSite.map(message => (
                <li key={message}>{message}</li>
              ))}
            </ul>
          </DisclosureRow>
        </div>
      </AdminSection>
    </AdminPage>
  )
}

export default EmailsScreen
