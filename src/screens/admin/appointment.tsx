import { formatInTimeZone } from 'date-fns-tz'
import { Copy, Mail, Pencil, Tag, UserRound } from 'lucide-react'
import { useState, useTransition } from 'react'
import { useLoaderData } from 'react-router'
import {
  AdminPage,
  AdminPageHeader,
  AdminSection,
  actionRowClass,
  CheckRow,
  LinkRow,
  Notice,
  rowListClass,
} from '@/components/admin/admin-page'
import { AppointmentEditForm } from '@/components/admin/appointment-edit-form'
import { AppointmentEmailStatus } from '@/components/admin/appointment-email-status'
import { MarkerBadges } from '@/components/admin/appointment-markers'
import { AppointmentPriceForm } from '@/components/admin/appointment-price'
import { AppointmentStatusActions } from '@/components/admin/appointment-status-actions'
import { CustomerCallButton } from '@/components/admin/customer-call-button'
import { DisclosureRow } from '@/components/admin/disclosure-row'
import { Button } from '@/components/ui/button'
import { Link } from '@/components/ui/link'
import { StatusBadge } from '@/components/ui/status-badge'
import { setAppointmentRealdeals } from '@/lib/actions/admin'
import { unusualStatus } from '@/lib/admin/appointment-status'
import { useRefresh } from '@/lib/api/refresh'
import { formatInstallmentChoice } from '@/lib/packages/domain'
import { RESERVATION_TIME_ZONE } from '@/lib/reservation/constants'
import { REALDEALS_NAME } from '@/lib/reservation/realdeals'
import { formatServiceLabel } from '@/lib/reservation/service-label'
import { formatAppointmentDate, formatSlotTime } from '@/lib/reservation/time'
import { capitalizeFirst, formatPrice } from '@/lib/utils/format'
import type { AppointmentResponse } from '@/pages/admin/appointment'

const AppointmentScreen = () => {
  const { appointment, visit, services, emailDeliveries } =
    useLoaderData<AppointmentResponse>()
  const router = useRefresh()
  const [pending, startTransition] = useTransition()
  // Lié à sa fiche : d'un soin à l'autre de la visite, l'écran reste monté.
  const [refusal, setRefusal] = useState<{ id: string; message: string }>()
  const startsAt = new Date(appointment.startsAt)
  const date = formatInTimeZone(startsAt, RESERVATION_TIME_ZONE, 'yyyy-MM-dd')
  const time = formatInTimeZone(startsAt, RESERVATION_TIME_ZONE, 'HH:mm')
  const customerName =
    [appointment.customerFirstName, appointment.customerLastName]
      .filter(Boolean)
      .join(' ') || 'Sans nom'
  const serviceLabel = formatServiceLabel(
    appointment.serviceNameSnapshot,
    appointment.categoryName,
  )
  const customerPackage = appointment.package
  const { allergies, preferences, internalNote } = appointment.customerNotes
  const remarks = [
    ['Sa remarque', appointment.comment],
    ['Préférences', preferences],
    ['Votre note', internalNote],
  ].filter(([, value]) => value)
  const status = unusualStatus[appointment.status]
  const confirmed = appointment.status === 'CONFIRMED'
  /** Ce qu'un geste sur toute la visite touche, celui-ci compris. */
  const visitServices = [
    { id: appointment.id, serviceLabel, startsAt: appointment.startsAt },
    ...visit.filter(service => service.status === 'CONFIRMED'),
  ].sort(
    (first, second) => Date.parse(first.startsAt) - Date.parse(second.startsAt),
  )

  return (
    <AdminPage>
      <AdminPageHeader
        backHref={`/admin?date=${date}`}
        backLabel="Agenda"
        title={customerName}
        aside={
          status ? (
            <StatusBadge variant={status.variant}>{status.label}</StatusBadge>
          ) : null
        }
      />

      <p className="mt-3 text-xl leading-snug font-medium">
        {capitalizeFirst(formatAppointmentDate(startsAt))}
      </p>
      <p className="mt-1 text-lg leading-relaxed">
        {serviceLabel},{' '}
        {customerPackage
          ? customerPackage.carriesRevenue
            ? `prix total du forfait ${formatPrice(customerPackage.priceCents)}, ${formatInstallmentChoice(customerPackage.installmentCount).toLowerCase()} sur place`
            : 'compris dans le forfait'
          : appointment.hasRealdeals
            ? REALDEALS_NAME
            : formatPrice(appointment.servicePriceCents)}
      </p>
      {customerPackage ? (
        <p className="mt-1 text-lg">
          <Link
            href={`/admin/customer-packages/${customerPackage.id}`}
            className="underline decoration-primary/35 underline-offset-5 hover:decoration-primary"
          >
            {customerPackage.name}
          </Link>
          , {customerPackage.usedSessions} séance
          {customerPackage.usedSessions > 1 ? 's' : ''} sur{' '}
          {customerPackage.sessionCount}
        </p>
      ) : null}
      {/* La remarque et les notes se lisent en entier juste dessous. */}
      <MarkerBadges
        className="mt-3"
        markers={{
          ...appointment.markers,
          allergies: false,
          comment: false,
          notes: false,
        }}
      />
      {allergies ? (
        <Notice tone="danger" className="mt-5">
          <strong className="font-medium">Allergies :</strong> {allergies}
        </Notice>
      ) : null}
      {remarks.length ? (
        <dl className="mt-5 space-y-3 rounded-lg bg-brand-subtle px-4 py-3.5 leading-relaxed">
          {remarks.map(([label, value]) => (
            <div key={label}>
              <dt className="text-sm text-muted-foreground">{label}</dt>
              <dd className="wrap-anywhere whitespace-pre-wrap">{value}</dd>
            </div>
          ))}
        </dl>
      ) : null}
      {appointment.customerEmail ? null : (
        <Notice tone="warning" className="mt-5">
          Aucune adresse e-mail : prévenez cette personne par téléphone en cas
          de changement.
        </Notice>
      )}

      <div className="mt-6 grid gap-2 sm:flex">
        {confirmed ? (
          <Button asChild size="lg">
            <Link href={`/admin/appointments/${appointment.id}/deplacer`}>
              Déplacer le rendez-vous
            </Link>
          </Button>
        ) : null}
        <CustomerCallButton
          phone={appointment.customerPhone}
          customerName={customerName}
        />
      </div>

      {visit.length ? (
        <AdminSection title="Dans la même visite">
          <ul className={rowListClass}>
            {visit.map(service => {
              const unusual = unusualStatus[service.status]
              return (
                <li key={service.id}>
                  <LinkRow
                    href={`/admin/appointments/${service.id}`}
                    title={service.serviceLabel}
                    detail={formatSlotTime(new Date(service.startsAt))}
                    aside={
                      unusual ? (
                        <StatusBadge variant={unusual.variant}>
                          {unusual.label}
                        </StatusBadge>
                      ) : null
                    }
                  />
                </li>
              )
            })}
          </ul>
        </AdminSection>
      ) : null}

      <AdminSection title="Autres actions">
        {/* D'un soin à l'autre de la visite, rien ne reste déplié ni en erreur. */}
        <ul key={appointment.id} className={rowListClass}>
          {appointment.customerId ? (
            <li>
              <Link
                href={`/admin/customers/${appointment.customerId}`}
                className={actionRowClass}
              >
                <UserRound aria-hidden="true" />
                <span className="group-hover:underline">
                  Voir la fiche du client
                </span>
              </Link>
            </li>
          ) : null}
          <li>
            <Link
              href={`/admin/appointments/new?duplicate=${appointment.id}`}
              className={actionRowClass}
            >
              <Copy aria-hidden="true" />
              <span className="group-hover:underline">
                Reprendre le même soin à une autre date
              </span>
            </Link>
          </li>
          {confirmed ? (
            <li>
              <DisclosureRow
                icon={<Pencil aria-hidden="true" />}
                label="Corriger les informations"
              >
                <AppointmentEditForm
                  key={`${appointment.id}-${appointment.startsAt}`}
                  services={services}
                  inVisit={visitServices.length > 1}
                  appointment={{
                    id: appointment.id,
                    serviceId: appointment.serviceId,
                    serviceLabel,
                    date,
                    time,
                    firstName: appointment.customerFirstName ?? '',
                    lastName: appointment.customerLastName,
                    email: appointment.customerEmail ?? '',
                    phone: appointment.customerPhone ?? '',
                    comment: appointment.comment ?? '',
                  }}
                />
              </DisclosureRow>
            </li>
          ) : null}
          {customerPackage || appointment.hasRealdeals || status ? null : (
            <li>
              <DisclosureRow
                icon={<Tag aria-hidden="true" />}
                label="Changer le prix"
              >
                <AppointmentPriceForm
                  key={appointment.servicePriceCents}
                  appointmentId={appointment.id}
                  priceCents={appointment.servicePriceCents}
                />
              </DisclosureRow>
            </li>
          )}
          <li>
            <DisclosureRow
              icon={<Mail aria-hidden="true" />}
              label={
                emailDeliveries[0]?.status === 'FAILED'
                  ? 'Un e-mail n’est pas parti'
                  : 'E-mails envoyés'
              }
            >
              <AppointmentEmailStatus deliveries={emailDeliveries} />
            </DisclosureRow>
          </li>
          {customerPackage ? null : (
            <li>
              <CheckRow
                label="Payé avec un bon Realdeals"
                className="gap-3"
                disabled={pending}
                checked={appointment.hasRealdeals}
                onChange={() =>
                  startTransition(async () => {
                    setRefusal(undefined)
                    const saved = await setAppointmentRealdeals(
                      appointment.id,
                      !appointment.hasRealdeals,
                    )
                    if (saved.ok) router.refresh()
                    else
                      setRefusal({
                        id: appointment.id,
                        message: saved.message,
                      })
                  })
                }
              />
              {refusal?.id === appointment.id ? (
                <Notice tone="danger" className="mb-3">
                  {refusal.message}
                </Notice>
              ) : null}
            </li>
          )}
          <AppointmentStatusActions
            appointmentId={appointment.id}
            status={appointment.status}
            startsAt={startsAt}
            visitServices={visitServices}
            hasEmail={appointment.customerEmail !== null}
          />
        </ul>
      </AdminSection>
    </AdminPage>
  )
}

export default AppointmentScreen
