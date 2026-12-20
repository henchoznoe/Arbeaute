import { Clock } from 'lucide-react'
import { useLoaderData } from 'react-router'
import { AdminPage, AdminPageHeader } from '@/components/admin/admin-page'
import { CustomerCallButton } from '@/components/admin/customer-call-button'
import { LateRequestActions } from '@/components/admin/late-request-actions'
import { EmptyState } from '@/components/ui/empty-state'
import { StatusBadge } from '@/components/ui/status-badge'
import { formatAppointmentPrice } from '@/lib/reservation/realdeals'
import { formatServiceLabel } from '@/lib/reservation/service-label'
import { formatAppointmentDate } from '@/lib/reservation/time'
import { capitalizeFirst } from '@/lib/utils/format'
import type { LateRequestsResponse } from '@/pages/admin/late-requests'

type AdminLateRequest = LateRequestsResponse['requests'][number]

const customerLabel = (request: AdminLateRequest): string =>
  [request.customer.firstName, request.customer.lastName]
    .filter(Boolean)
    .join(' ') || 'Sans nom'

/**
 * Une demande dont l'heure est passée sans réponse est périmée d'elle-même :
 * rien ne la balaie, l'état se déduit à la lecture.
 */
const isLateRequestExpired = (request: AdminLateRequest, now: Date): boolean =>
  request.status === 'PENDING' && new Date(request.requestedStartsAt) <= now

const LateRequestsScreen = () => {
  const { requests, now: serverNow } = useLoaderData<LateRequestsResponse>()
  const now = new Date(serverNow)

  const waiting = requests.filter(
    request =>
      request.status === 'PENDING' && !isLateRequestExpired(request, now),
  )
  const settled = requests.filter(
    request =>
      request.status !== 'PENDING' || isLateRequestExpired(request, now),
  )

  return (
    <AdminPage>
      <AdminPageHeader
        backHref="/admin/a-traiter"
        backLabel="À traiter"
        eyebrow="Arbeauté"
        title="Demandes de dernière minute"
        icon={Clock}
        description="Répondez aux heures demandées avant qu’elles ne soient prises."
      />

      {waiting.length === 0 ? (
        <EmptyState
          icon={<Clock className="size-5" />}
          title="Aucune demande en attente"
          description="Vous n’avez rien à décider pour le moment."
        />
      ) : (
        <ul className="grid gap-4">
          {waiting.map(request => (
            <li
              key={request.id}
              className="rounded-2xl border bg-card p-5 shadow-sm"
            >
              <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0">
                  <p className="font-heading text-lg font-bold">
                    {capitalizeFirst(
                      formatAppointmentDate(
                        new Date(request.requestedStartsAt),
                      ),
                    )}
                  </p>
                  <p className="mt-1 text-sm text-muted-foreground">
                    {formatServiceLabel(
                      request.serviceNameSnapshot,
                      request.categoryName,
                    )}{' '}
                    · {request.serviceDurationMinutes} min ·{' '}
                    <span className="text-price">
                      {formatAppointmentPrice(request)}
                    </span>
                  </p>
                </div>
                <StatusBadge variant="warning">En attente</StatusBadge>
              </div>

              <div className="mt-4 flex flex-wrap items-center gap-3 border-t pt-4">
                <p className="text-sm font-medium">{customerLabel(request)}</p>
                <CustomerCallButton
                  phone={request.customer.phone}
                  customerName={customerLabel(request)}
                  className="ml-auto"
                />
              </div>

              {request.comment?.trim() ? (
                <p className="mt-3 rounded-xl bg-muted p-3 text-sm">
                  « {request.comment.trim()} »
                </p>
              ) : null}

              <LateRequestActions
                requestId={request.id}
                momentLabel={formatAppointmentDate(
                  new Date(request.requestedStartsAt),
                )}
                customerLabel={customerLabel(request)}
              />
            </li>
          ))}
        </ul>
      )}

      {settled.length > 0 ? (
        <section className="mt-10">
          <h2 className="font-heading text-lg font-bold">Déjà traitées</h2>
          <ul className="mt-4 grid gap-2">
            {settled.map(request => (
              <li
                key={request.id}
                className="flex flex-wrap items-center gap-3 rounded-xl border bg-card px-4 py-3 text-sm"
              >
                <span className="min-w-0 font-medium">
                  {capitalizeFirst(
                    formatAppointmentDate(new Date(request.requestedStartsAt)),
                  )}
                </span>
                <span className="text-muted-foreground">
                  {customerLabel(request)}
                </span>
                <span className="ml-auto">
                  {request.status === 'ACCEPTED' ? (
                    <StatusBadge variant="success">Acceptée</StatusBadge>
                  ) : request.status === 'DECLINED' ? (
                    <StatusBadge variant="neutral">Refusée</StatusBadge>
                  ) : request.status === 'WITHDRAWN' ? (
                    <StatusBadge variant="neutral">Retirée</StatusBadge>
                  ) : (
                    // Une demande en attente dont l'heure est passée : personne
                    // n'a répondu, et il n'y a plus rien à décider.
                    <StatusBadge variant="neutral">Dépassée</StatusBadge>
                  )}
                </span>
              </li>
            ))}
          </ul>
        </section>
      ) : null}
    </AdminPage>
  )
}

export default LateRequestsScreen
