import {
  CalendarClock,
  ChevronRight,
  Gift,
  History,
  UserRound,
} from 'lucide-react'
import { useState } from 'react'
import { useLoaderData, useNavigate } from 'react-router'
import { AdminPage, AdminPageHeader } from '@/components/admin/admin-page'
import { AppointmentStatusActions } from '@/components/admin/appointment-status-actions'
import {
  CustomerProfileForm,
  CustomerQuickActions,
} from '@/components/admin/customer-profile-controls'
import { EmptyState } from '@/components/ui/empty-state'
import { Link } from '@/components/ui/link'
import { StatusBadge } from '@/components/ui/status-badge'
import { openCustomerPackage } from '@/lib/actions/admin-customers'
import type { AppointmentStatus } from '@/lib/admin/types'
import { formatInstallmentChoice } from '@/lib/packages/domain'
import { formatAppointmentPrice } from '@/lib/reservation/realdeals'
import { formatServiceLabel } from '@/lib/reservation/service-label'
import { formatCompactMoment, formatDayDate } from '@/lib/reservation/time'
import { capitalizeFirst, formatPrice } from '@/lib/utils/format'
import type { CustomerResponse } from '@/pages/admin/customer'

const statusLabels: Record<AppointmentStatus, string> = {
  CONFIRMED: 'Confirmé',
  COMPLETED: 'Terminé',
  CANCELLED: 'Annulé',
  NO_SHOW: 'Absence',
}

const statusVariants = {
  CONFIRMED: 'success',
  COMPLETED: 'info',
  CANCELLED: 'neutral',
  NO_SHOW: 'danger',
} as const

const CustomerAppointmentList = ({
  appointments,
  emptyTitle,
  emptyDescription,
}: Readonly<{
  appointments: CustomerResponse['profile']['upcoming']
  emptyTitle: string
  emptyDescription: string
}>) => {
  if (!appointments.length)
    return (
      <EmptyState
        title={emptyTitle}
        description={emptyDescription}
        className="mt-3 py-7"
      />
    )
  return (
    <ol className="mt-3 space-y-2">
      {appointments.map(appointment => (
        <li key={appointment.id}>
          <article className="rounded-2xl border bg-background p-3">
            <Link
              href={`/admin/appointments/${appointment.id}`}
              className="flex min-h-11 items-start gap-3 transition hover:text-primary"
            >
              <span className="min-w-0 flex-1">
                <span className="block text-sm font-semibold">
                  {capitalizeFirst(
                    formatCompactMoment(new Date(appointment.startsAt)),
                  )}
                </span>
                <span className="mt-1 block truncate text-xs text-muted-foreground">
                  {formatServiceLabel(
                    appointment.serviceNameSnapshot,
                    appointment.service.category?.name,
                  )}{' '}
                  ·{' '}
                  {appointment.packageSession
                    ? appointment.packageSession.customerPackage
                        .revenueAppointmentId === appointment.id
                      ? `Prix total ${formatPrice(appointment.packageSession.customerPackage.packagePriceCents)} · ${formatInstallmentChoice(appointment.packageSession.customerPackage.installmentCount).toLowerCase()}`
                      : 'Inclus dans le forfait'
                    : formatAppointmentPrice(appointment)}
                </span>
                <span className="mt-2 block">
                  <StatusBadge variant={statusVariants[appointment.status]}>
                    {statusLabels[appointment.status]}
                  </StatusBadge>
                  {/* Un rendez-vous ancien, saisi avant que l'adresse ne
                      devienne obligatoire : aucun message ne peut l'atteindre. */}
                  {appointment.customerEmail ? null : (
                    <span className="ml-2 text-xs text-muted-foreground">
                      Sans adresse e-mail
                    </span>
                  )}
                </span>
              </span>
              <ChevronRight className="mt-2 size-4 shrink-0 text-muted-foreground" />
            </Link>
            <AppointmentStatusActions
              appointmentId={appointment.id}
              status={appointment.status}
              startsAt={new Date(appointment.startsAt)}
              compact
              className="mt-2 border-t pt-3"
            />
          </article>
        </li>
      ))}
    </ol>
  )
}

const CustomerScreen = () => {
  const { profile, customerPackages, packageTemplates } =
    useLoaderData<CustomerResponse>()
  const navigate = useNavigate()
  const [openError, setOpenError] = useState<string | null>(null)
  const { customer } = profile
  const customerName = [customer.firstName, customer.lastName]
    .filter(Boolean)
    .join(' ')

  const openPackage = async (formData: FormData) => {
    const result = await openCustomerPackage({
      customerId: customer.id,
      packageId: String(formData.get('packageId') ?? ''),
      installmentCount: Number(formData.get('installmentCount')),
    })
    if (result.ok && result.id)
      navigate(`/admin/customer-packages/${result.id}`)
    else setOpenError(result.message)
  }

  return (
    <AdminPage>
      <AdminPageHeader
        backHref="/admin/search"
        backLabel="Recherche"
        icon={UserRound}
        title={customerName}
        description={`Client depuis le ${formatDayDate(new Date(customer.firstSeenAt))} · dernière activité le ${formatDayDate(new Date(customer.lastSeenAt))}`}
      />
      <div className="rounded-b-2xl border-x border-b bg-card px-4 pb-4">
        <CustomerQuickActions customerId={customer.id} phone={customer.phone} />
      </div>

      <section className="mt-4 rounded-2xl border bg-card p-4 shadow-sm sm:p-5">
        <div className="flex items-center gap-2">
          <Gift className="size-5 text-primary" />
          <h2 className="text-lg font-semibold">Forfaits</h2>
        </div>
        <div className="mt-3 space-y-2">
          {customerPackages.map(item => (
            <Link
              key={item.id}
              href={`/admin/customer-packages/${item.id}`}
              className="flex min-h-12 items-center justify-between rounded-xl border px-4 py-2"
            >
              <span>
                <span className="block font-medium">
                  {item.packageNameSnapshot}
                </span>
                <span className="text-xs text-muted-foreground">
                  {item.usedSessions}/{item.sessionCountSnapshot} séances
                  utilisées ou réservées
                </span>
              </span>
              <ChevronRight className="size-4" />
            </Link>
          ))}
        </div>
        {packageTemplates.length > 0 ? (
          <form
            action={openPackage}
            className="mt-4 grid gap-3 sm:grid-cols-[1fr_auto_auto]"
          >
            <select
              name="packageId"
              required
              className="min-h-11 rounded-xl border bg-background px-3"
            >
              <option value="">Choisir un forfait</option>
              {packageTemplates.map(item => (
                <option key={item.id} value={item.id}>
                  {item.name}
                </option>
              ))}
            </select>
            <select
              name="installmentCount"
              className="min-h-11 rounded-xl border bg-background px-3"
            >
              <option value="1">En une fois</option>
              <option value="2">En 2 fois</option>
              <option value="3">En 3 fois</option>
            </select>
            <button
              type="submit"
              className="min-h-11 rounded-xl bg-primary px-4 font-medium text-primary-foreground"
            >
              Ouvrir le forfait
            </button>
          </form>
        ) : null}
        {openError ? (
          <p role="alert" className="mt-3 text-sm text-destructive">
            {openError}
          </p>
        ) : null}
      </section>

      <section className="mt-4 rounded-2xl border bg-card p-4 shadow-sm sm:p-5">
        <div className="flex items-center gap-2">
          <CalendarClock className="size-5 text-primary" />
          <h2 className="text-lg font-semibold">Prochains rendez-vous</h2>
        </div>
        <CustomerAppointmentList
          appointments={profile.upcoming}
          emptyTitle="Aucun rendez-vous à venir"
          emptyDescription="Utilisez « Ajouter un rendez-vous » pour préparer la prochaine visite."
        />
      </section>

      <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
        <CustomerProfileForm customer={customer} />
        <section className="rounded-2xl border bg-card p-4 shadow-sm sm:p-5">
          <div className="flex items-center gap-2">
            <History className="size-5 text-primary" />
            <h2 className="text-lg font-semibold">Historique récent</h2>
          </div>
          <p className="mt-2 text-xs text-muted-foreground">
            {profile.totalAppointments} rendez-vous au total
            {profile.totalVisits > 0
              ? ` · ${profile.totalVisits} visite${profile.totalVisits > 1 ? 's' : ''}`
              : ''}
            {profile.statusCounts.CANCELLED > 0
              ? ` · ${profile.statusCounts.CANCELLED} annulé${profile.statusCounts.CANCELLED > 1 ? 's' : ''}`
              : ''}
            {profile.statusCounts.NO_SHOW > 0
              ? ` · ${profile.statusCounts.NO_SHOW} absence${profile.statusCounts.NO_SHOW > 1 ? 's' : ''}`
              : ''}
          </p>
          {profile.usualServiceLabel ? (
            <p className="mt-2 text-sm">
              <span className="text-muted-foreground">Soin habituel :</span>{' '}
              {profile.usualServiceLabel}
            </p>
          ) : null}
          <CustomerAppointmentList
            appointments={profile.history}
            emptyTitle="Aucun historique"
            emptyDescription="Les rendez-vous passés apparaîtront ici."
          />
          {profile.totalAppointments >
          profile.upcoming.length + profile.history.length ? (
            <p className="mt-3 text-center text-xs text-muted-foreground">
              Affichage limité aux 10 prochains et 30 derniers rendez-vous.
            </p>
          ) : null}
        </section>
      </div>
    </AdminPage>
  )
}

export default CustomerScreen
