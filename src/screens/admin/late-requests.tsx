import { useLoaderData } from 'react-router'
import {
  AdminPage,
  AdminPageHeader,
  AdminSection,
  rowListClass,
} from '@/components/admin/admin-page'
import { CustomerCallButton } from '@/components/admin/customer-call-button'
import { LateRequestActions } from '@/components/admin/late-request-actions'
import { EmptyState } from '@/components/ui/empty-state'
import { formatAppointmentPrice } from '@/lib/reservation/realdeals'
import { formatServiceLabel } from '@/lib/reservation/service-label'
import { formatSlotTime, formatUpcomingMoment } from '@/lib/reservation/time'
import { capitalizeFirst, formatDuration } from '@/lib/utils/format'
import type { LateRequestsResponse } from '@/pages/admin/late-requests'

type AdminLateRequest = LateRequestsResponse['requests'][number]

const customerLabel = (request: AdminLateRequest): string =>
  [request.customer.firstName, request.customer.lastName]
    .filter(Boolean)
    .join(' ') || 'Sans nom'

/** `PENDING` ici : la limite vient de passer, la clôture suit dans les minutes. */
const outcomes: Record<AdminLateRequest['status'], string> = {
  ACCEPTED: 'Acceptée',
  DECLINED: 'Refusée',
  WITHDRAWN: 'Retirée par la personne',
  PENDING: 'Restée sans réponse',
  EXPIRED: 'Restée sans réponse',
}

const LateRequestsScreen = () => {
  const { requests, now: serverNow } = useLoaderData<LateRequestsResponse>()
  const now = new Date(serverNow)
  const waiting = requests.filter(
    request => request.status === 'PENDING' && new Date(request.answerBy) > now,
  )
  const settled = requests.filter(request => !waiting.includes(request))

  return (
    <AdminPage>
      <AdminPageHeader
        backHref="/admin"
        backLabel="Agenda"
        title="Demandes de dernière minute"
        description={
          waiting.length
            ? 'Ces heures restent libres pour tout le monde tant que vous n’avez pas répondu.'
            : undefined
        }
      />

      {waiting.length ? (
        <ul className="mt-6 space-y-4">
          {waiting.map(request => {
            const moment = formatUpcomingMoment(
              new Date(request.requestedStartsAt),
            )
            return (
              <li key={request.id} className="rounded-xl bg-brand-soft p-5">
                <h2 className="font-heading text-2xl">
                  {capitalizeFirst(moment)}
                </h2>
                <p className="mt-2 text-lg font-medium">
                  {customerLabel(request)}
                </p>
                <p className="text-lg leading-snug">
                  {formatServiceLabel(
                    request.serviceNameSnapshot,
                    request.categoryName,
                  )}
                  , {formatDuration(request.serviceDurationMinutes)},{' '}
                  {formatAppointmentPrice(request)}
                </p>
                <p className="mt-2 leading-relaxed">
                  Répondez avant {formatSlotTime(new Date(request.answerBy))}.
                  Ensuite, la demande est close et la personne reçoit un e-mail.
                </p>
                {request.comment?.trim() ? (
                  <p className="mt-4 rounded-lg bg-background px-4 py-3 leading-relaxed">
                    « {request.comment.trim()} »
                  </p>
                ) : null}
                <LateRequestActions
                  requestId={request.id}
                  momentLabel={moment}
                  customerLabel={customerLabel(request)}
                />
                <CustomerCallButton
                  phone={request.customer.phone}
                  customerName={customerLabel(request)}
                  className="mt-2 max-sm:w-full"
                />
              </li>
            )
          })}
        </ul>
      ) : (
        <EmptyState title="Aucune demande en attente" className="mt-6" />
      )}

      {settled.length > 0 ? (
        <AdminSection title="Demandes précédentes">
          <ul className={rowListClass}>
            {settled.map(request => (
              <li
                key={request.id}
                className="flex flex-wrap items-baseline justify-between gap-x-4 py-3.5"
              >
                <span>
                  <span className="font-medium">{customerLabel(request)}</span>
                  <span className="block text-muted-foreground">
                    {capitalizeFirst(
                      formatUpcomingMoment(new Date(request.requestedStartsAt)),
                    )}
                  </span>
                </span>
                <span className="text-muted-foreground">
                  {outcomes[request.status]}
                </span>
              </li>
            ))}
          </ul>
        </AdminSection>
      ) : null}
    </AdminPage>
  )
}

export default LateRequestsScreen
