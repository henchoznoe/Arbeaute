import { useState } from 'react'
import { useLoaderData } from 'react-router'
import {
  AdminPage,
  AdminPageHeader,
  AdminSection,
  CheckRow,
  rowListClass,
} from '@/components/admin/admin-page'
import { PackageCreditChoice } from '@/components/admin/package-credit-choice'
import { ErrorNote } from '@/components/reservation/wizard-parts'
import { Button } from '@/components/ui/button'
import { ConfirmDialog } from '@/components/ui/confirm-dialog'
import { FormField, formControlClass } from '@/components/ui/form-field'
import { Link } from '@/components/ui/link'
import { StatusBadge } from '@/components/ui/status-badge'
import { SubmitButton } from '@/components/ui/submit-button'
import {
  attachAppointmentsToPackage,
  cancelCustomerPackage,
  detachAppointmentFromPackage,
  extendCustomerPackage,
  updateCustomerPackageInstallments,
} from '@/lib/actions/admin-customers'
import { unusualStatus } from '@/lib/admin/appointment-status'
import { useRefresh } from '@/lib/api/refresh'
import { getPackageCreditSummary } from '@/lib/packages/domain'
import {
  addLocalDays,
  formatAppointmentDate,
  formatDayDate,
  getLocalDateKey,
} from '@/lib/reservation/time'
import { capitalizeFirst, formatPrice } from '@/lib/utils/format'
import type { CustomerPackageResponse } from '@/pages/admin/customer-package'

const CustomerPackageScreen = () => {
  const { item, now: serverNow } = useLoaderData<CustomerPackageResponse>()
  const router = useRefresh()
  const [error, setError] = useState<string | null>(null)
  const now = new Date(serverNow)
  const credits = getPackageCreditSummary(
    item.sessionCountSnapshot,
    item.sessions,
  )
  const expiry = item.expiresAt ? new Date(item.expiresAt) : null
  const active = item.status === 'ACTIVE'
  const canBook = active && credits.remaining > 0
  const hasFutureAppointment = item.sessions.some(
    session =>
      session.appointment.status === 'CONFIRMED' &&
      new Date(session.appointment.startsAt) > now,
  )
  const hasPendingDecision = item.sessions.some(
    session => session.creditState === 'DECISION_REQUIRED',
  )

  /** Un refus s'affiche en tête de page ; une réussite relit le forfait. */
  const settle = (result: { ok: boolean; message: string }) => {
    setError(result.ok ? null : result.message)
    if (result.ok) router.refresh()
    else window.scrollTo({ top: 0 })
  }

  return (
    <AdminPage>
      <AdminPageHeader
        backHref={`/admin/customers/${item.customerId}`}
        backLabel="Fiche du client"
        title={item.packageNameSnapshot}
        aside={
          active ? null : <StatusBadge variant="neutral">Annulé</StatusBadge>
        }
        description={`${formatPrice(item.packagePriceCents)}, ${expiry ? `valable jusqu’au ${formatDayDate(expiry)}` : 'la durée de validité commence au premier rendez-vous'}`}
      />
      {error ? <ErrorNote>{error}</ErrorNote> : null}

      <div className="mt-6 rounded-xl bg-brand-soft p-5">
        <p className="text-xl font-medium">
          {credits.remaining > 0
            ? `Encore ${credits.remaining} séance${credits.remaining > 1 ? 's' : ''} sur ${item.sessionCountSnapshot}`
            : `Les ${item.sessionCountSnapshot} séances sont prises`}
        </p>
        {canBook && (!expiry || expiry > now) ? (
          <Button asChild size="lg" className="mt-4 max-sm:w-full">
            <Link href={`/admin/appointments/new?customerPackageId=${item.id}`}>
              Ajouter une séance
            </Link>
          </Button>
        ) : null}
      </div>

      {item.sessions.length ? (
        <AdminSection title="Séances">
          <ul className={rowListClass}>
            {item.sessions.map(session => {
              const { appointment } = session
              const status = unusualStatus[appointment.status]
              const upcoming =
                appointment.status === 'CONFIRMED' &&
                new Date(appointment.startsAt) > now
              return (
                <li key={session.id} className="py-4">
                  <div className="flex items-start justify-between gap-3">
                    <Link
                      href={`/admin/appointments/${appointment.id}`}
                      className="text-lg leading-snug font-medium underline-offset-4 hover:underline"
                    >
                      {capitalizeFirst(
                        formatAppointmentDate(new Date(appointment.startsAt)),
                      )}
                    </Link>
                    {status ? (
                      <StatusBadge variant={status.variant}>
                        {status.label}
                      </StatusBadge>
                    ) : null}
                  </div>
                  <p className="text-muted-foreground">
                    {appointment.serviceNameSnapshot}
                    {session.creditState === 'RETURNED'
                      ? ', séance redonnée'
                      : status && session.creditState === 'COUNTED'
                        ? ', comptée comme utilisée'
                        : ''}
                  </p>
                  {session.creditState === 'DECISION_REQUIRED' ? (
                    <>
                      <p className="mt-3 font-medium">
                        Cette séance n’a pas eu lieu. Qu’en faites-vous ?
                      </p>
                      <PackageCreditChoice
                        sessionId={session.id}
                        onDone={settle}
                      />
                    </>
                  ) : null}
                  {upcoming ? (
                    <form
                      action={async () =>
                        settle(await detachAppointmentFromPackage(session.id))
                      }
                      className="mt-2"
                    >
                      <SubmitButton
                        variant="outline"
                        size="sm"
                        pendingLabel="Un instant…"
                      >
                        Sortir du forfait
                      </SubmitButton>
                    </form>
                  ) : null}
                </li>
              )
            })}
          </ul>
        </AdminSection>
      ) : null}

      {canBook && item.candidates.length > 0 ? (
        <AdminSection
          title="Ajouter des rendez-vous déjà pris"
          description="Cochez ceux qui font partie de ce forfait"
        >
          <form
            action={async formData =>
              settle(
                await attachAppointmentsToPackage(
                  item.id,
                  formData.getAll('appointmentId').map(String),
                ),
              )
            }
          >
            <div className={rowListClass}>
              {item.candidates.map(appointment => (
                <CheckRow
                  key={appointment.id}
                  name="appointmentId"
                  value={appointment.id}
                  label={capitalizeFirst(
                    formatAppointmentDate(new Date(appointment.startsAt)),
                  )}
                  help={appointment.serviceNameSnapshot}
                />
              ))}
            </div>
            <SubmitButton
              variant="outline"
              pendingLabel="Un instant…"
              className="mt-4"
            >
              Ajouter au forfait
            </SubmitButton>
          </form>
        </AdminSection>
      ) : null}

      <AdminSection title="Paiement et durée">
        <form
          key={item.installmentCount}
          action={async formData =>
            settle(
              await updateCustomerPackageInstallments(
                item.id,
                Number(formData.get('installmentCount')),
              ),
            )
          }
          className="flex flex-wrap items-end gap-2"
        >
          <FormField
            controlId="package-installments"
            label="Paiement sur place"
            className="min-w-52 flex-1 sm:max-w-xs"
          >
            <select
              id="package-installments"
              name="installmentCount"
              defaultValue={String(item.installmentCount)}
              className={formControlClass}
            >
              <option value="1">En une fois</option>
              <option value="2">En 2 fois</option>
              <option value="3">En 3 fois</option>
            </select>
          </FormField>
          <SubmitButton variant="outline" size="lg" pendingLabel="Un instant…">
            Enregistrer
          </SubmitButton>
        </form>
        {active && expiry ? (
          <form
            action={async formData =>
              settle(
                await extendCustomerPackage(
                  item.id,
                  String(formData.get('expiresOn') ?? ''),
                ),
              )
            }
            className="mt-6 flex flex-wrap items-end gap-2"
          >
            <FormField
              controlId="package-expiry"
              label="Prolonger jusqu’au"
              className="min-w-52 flex-1 sm:max-w-xs"
            >
              <input
                id="package-expiry"
                type="date"
                name="expiresOn"
                required
                min={addLocalDays(getLocalDateKey(expiry), 1)}
                className={formControlClass}
              />
            </FormField>
            <SubmitButton
              variant="outline"
              size="lg"
              pendingLabel="Un instant…"
            >
              Prolonger
            </SubmitButton>
          </form>
        ) : null}
      </AdminSection>

      {active ? (
        <AdminSection
          title="Annuler ce forfait"
          description={
            hasFutureAppointment
              ? 'Annulez d’abord les rendez-vous à venir, ou sortez-les du forfait.'
              : hasPendingDecision
                ? 'Décidez d’abord de la séance qui n’a pas eu lieu.'
                : 'Plus aucune séance ne pourra être prise. Les rendez-vous passés restent visibles.'
          }
        >
          <ConfirmDialog
            title="Annuler ce forfait ?"
            description="Plus aucune séance ne pourra être prise avec ce forfait."
            confirmLabel="Oui, annuler ce forfait"
            cancelLabel="Non, le garder"
            onConfirm={async () => settle(await cancelCustomerPackage(item.id))}
            trigger={
              <Button
                type="button"
                variant="destructive"
                disabled={hasFutureAppointment || hasPendingDecision}
              >
                Annuler le forfait
              </Button>
            }
          />
        </AdminSection>
      ) : null}
    </AdminPage>
  )
}

export default CustomerPackageScreen
