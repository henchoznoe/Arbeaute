import { Plus } from 'lucide-react'
import { useState } from 'react'
import { useLoaderData, useNavigate } from 'react-router'
import {
  AdminPage,
  AdminPageHeader,
  AdminSection,
  LinkRow,
  rowListClass,
} from '@/components/admin/admin-page'
import { CustomerCallButton } from '@/components/admin/customer-call-button'
import { CustomerMerge } from '@/components/admin/customer-merge'
import { CustomerProfileForm } from '@/components/admin/customer-profile-form'
import { DisclosureRow } from '@/components/admin/disclosure-row'
import { EmailList } from '@/components/admin/email-list'
import { ErrorNote } from '@/components/reservation/wizard-parts'
import { Button } from '@/components/ui/button'
import { FormField, formControlClass } from '@/components/ui/form-field'
import { Link } from '@/components/ui/link'
import { StatusBadge } from '@/components/ui/status-badge'
import { SubmitButton } from '@/components/ui/submit-button'
import { openCustomerPackage } from '@/lib/actions/admin-customers'
import { unusualStatus } from '@/lib/admin/appointment-status'
import { formatAppointmentPrice } from '@/lib/reservation/realdeals'
import { formatServiceLabel } from '@/lib/reservation/service-label'
import { formatAppointmentDate, formatDayDate } from '@/lib/reservation/time'
import { capitalizeFirst, formatPrice } from '@/lib/utils/format'
import type { CustomerResponse } from '@/pages/admin/customer'

type CustomerAppointment = CustomerResponse['profile']['upcoming'][number]

const priceLabel = (appointment: CustomerAppointment): string => {
  const bought = appointment.packageSession?.customerPackage
  if (!bought) return formatAppointmentPrice(appointment)
  return bought.revenueAppointmentId === appointment.id
    ? `forfait à ${formatPrice(bought.packagePriceCents)}`
    : 'compris dans un forfait'
}

const AppointmentRows = ({
  appointments,
}: Readonly<{ appointments: CustomerAppointment[] }>) => (
  <ol className={rowListClass}>
    {appointments.map(appointment => {
      const status = unusualStatus[appointment.status]
      return (
        <li key={appointment.id}>
          <LinkRow
            href={`/admin/appointments/${appointment.id}`}
            title={capitalizeFirst(
              formatAppointmentDate(new Date(appointment.startsAt)),
            )}
            detail={`${formatServiceLabel(appointment.serviceNameSnapshot, appointment.service.category?.name)}, ${priceLabel(appointment)}`}
            aside={
              status ? (
                <StatusBadge variant={status.variant}>
                  {status.label}
                </StatusBadge>
              ) : null
            }
          />
        </li>
      )
    })}
  </ol>
)

const CustomerScreen = () => {
  const { profile, customerPackages, packageTemplates, emails, lookalikes } =
    useLoaderData<CustomerResponse>()
  const navigate = useNavigate()
  const [openError, setOpenError] = useState<string | null>(null)
  const { customer, statusCounts } = profile
  const customerName =
    [customer.firstName, customer.lastName].filter(Boolean).join(' ') ||
    'Sans nom'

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

  const summary = [
    profile.totalVisits
      ? `${profile.totalVisits} visite${profile.totalVisits > 1 ? 's' : ''}`
      : 'Aucune visite',
    statusCounts.CANCELLED > 0 &&
      `${statusCounts.CANCELLED} rendez-vous annulé${statusCounts.CANCELLED > 1 ? 's' : ''}`,
    statusCounts.NO_SHOW > 0 &&
      `${statusCounts.NO_SHOW} absence${statusCounts.NO_SHOW > 1 ? 's' : ''}`,
  ]
    .filter(Boolean)
    .join(', ')

  return (
    <AdminPage>
      <AdminPageHeader
        backHref="/admin/customers"
        backLabel="Clients"
        title={customerName}
        description={
          <>
            {summary} depuis le {formatDayDate(new Date(customer.firstSeenAt))}
            {profile.usualServiceLabel ? (
              <span className="block">
                Soin le plus fréquent : {profile.usualServiceLabel}
              </span>
            ) : null}
          </>
        }
      />
      <div className="mt-6 grid gap-2 sm:flex">
        <Button asChild size="lg">
          <Link href={`/admin/appointments/new?customerId=${customer.id}`}>
            <Plus className="size-4" /> Ajouter un rendez-vous
          </Link>
        </Button>
        <CustomerCallButton
          phone={customer.phone}
          customerName={customerName}
        />
      </div>

      <AdminSection title="À venir">
        {profile.upcoming.length ? (
          <AppointmentRows appointments={profile.upcoming} />
        ) : (
          <p className="text-lg text-muted-foreground">
            Aucun rendez-vous à venir
          </p>
        )}
      </AdminSection>

      <AdminSection title="Coordonnées et notes">
        <CustomerProfileForm customer={customer} />
      </AdminSection>

      {customerPackages.length || packageTemplates.length ? (
        <AdminSection title="Forfaits">
          <ul className={rowListClass}>
            {customerPackages.map(item => (
              <li key={item.id}>
                <LinkRow
                  href={`/admin/customer-packages/${item.id}`}
                  title={item.packageNameSnapshot}
                  detail={`${item.usedSessions} séance${item.usedSessions > 1 ? 's prises' : ' prise'} sur ${item.sessionCountSnapshot}`}
                />
              </li>
            ))}
            {packageTemplates.length ? (
              <li>
                <DisclosureRow
                  icon={<Plus aria-hidden="true" />}
                  label="Vendre un forfait"
                >
                  <form
                    action={openPackage}
                    className="grid gap-4 pt-1 pb-5 sm:grid-cols-2"
                  >
                    <FormField controlId="package-id" label="Forfait">
                      <select
                        id="package-id"
                        name="packageId"
                        required
                        className={formControlClass}
                      >
                        <option value="">Choisir</option>
                        {packageTemplates.map(item => (
                          <option key={item.id} value={item.id}>
                            {item.name}
                          </option>
                        ))}
                      </select>
                    </FormField>
                    <FormField
                      controlId="package-installments"
                      label="Paiement"
                    >
                      <select
                        id="package-installments"
                        name="installmentCount"
                        className={formControlClass}
                      >
                        <option value="1">En une fois</option>
                        <option value="2">En 2 fois</option>
                        <option value="3">En 3 fois</option>
                      </select>
                    </FormField>
                    {openError ? (
                      <div className="sm:col-span-2">
                        <ErrorNote>{openError}</ErrorNote>
                      </div>
                    ) : null}
                    <SubmitButton
                      pendingLabel="Un instant…"
                      className="justify-self-start"
                    >
                      Enregistrer la vente
                    </SubmitButton>
                  </form>
                </DisclosureRow>
              </li>
            ) : null}
          </ul>
        </AdminSection>
      ) : null}

      {profile.history.length ? (
        <AdminSection title="Passés ou annulés">
          <AppointmentRows appointments={profile.history} />
          {profile.totalAppointments >
          profile.upcoming.length + profile.history.length ? (
            <p className="mt-3 text-muted-foreground">
              Les plus anciens ne sont pas affichés
            </p>
          ) : null}
        </AdminSection>
      ) : null}

      <AdminSection title="Deux fiches pour la même personne ?">
        <CustomerMerge
          kept={{ id: customer.id, name: customerName, email: customer.email }}
          lookalikes={lookalikes}
        />
      </AdminSection>

      {emails.length ? (
        <AdminSection title="E-mails">
          <EmailList deliveries={emails} on="customer" />
          <Link
            href={`/admin/emails?customer=${customer.id}`}
            className="mt-3 inline-flex min-h-11 items-center underline underline-offset-4"
          >
            Voir tous ses e-mails
          </Link>
        </AdminSection>
      ) : null}
    </AdminPage>
  )
}

export default CustomerScreen
