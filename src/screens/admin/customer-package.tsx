import { useState } from 'react'
import { useLoaderData } from 'react-router'
import { AdminPage, AdminPageHeader } from '@/components/admin/admin-page'
import { Link } from '@/components/ui/link'
import {
  attachAppointmentsToPackage,
  cancelCustomerPackage,
  decidePackageCredit,
  detachAppointmentFromPackage,
  extendCustomerPackage,
  updateCustomerPackageInstallments,
} from '@/lib/actions/admin-customers'
import type { AppointmentStatus } from '@/lib/admin/types'
import { useRefresh } from '@/lib/api/refresh'
import {
  formatInstallmentChoice,
  getPackageCreditSummary,
} from '@/lib/packages/domain'
import {
  addLocalDays,
  formatAppointmentDate,
  getLocalDateKey,
} from '@/lib/reservation/time'
import { formatPrice } from '@/lib/utils/format'
import type { CustomerPackageResponse } from '@/pages/admin/customer-package'

const appointmentStatusLabels: Record<AppointmentStatus, string> = {
  CONFIRMED: 'Confirmé',
  COMPLETED: 'Terminé',
  CANCELLED: 'Annulé',
  NO_SHOW: 'Absence',
}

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
  const candidates = item.candidates
  const hasFutureAppointment = item.sessions.some(
    session =>
      session.appointment.status === 'CONFIRMED' &&
      new Date(session.appointment.startsAt) > now,
  )
  const hasPendingDecision = item.sessions.some(
    session => session.creditState === 'DECISION_REQUIRED',
  )

  /** Un refus s'affiche en tête de page ; une réussite relit le forfait. */
  const run = async (
    change: () => Promise<{ ok: boolean; message: string }>,
  ) => {
    const result = await change()
    setError(result.ok ? null : result.message)
    if (result.ok) router.refresh()
  }

  return (
    <AdminPage>
      <AdminPageHeader
        backHref={`/admin/customers/${item.customerId}`}
        backLabel="Client"
        title={item.packageNameSnapshot}
        description={`${credits.remaining} séance${credits.remaining > 1 ? 's' : ''} restante${credits.remaining > 1 ? 's' : ''} · prix total ${formatPrice(item.packagePriceCents)} · ${formatInstallmentChoice(item.installmentCount).toLowerCase()} sur place`}
      />
      {error ? (
        <p
          role="alert"
          className="mt-4 rounded-2xl border border-destructive/30 bg-destructive/10 p-4 text-sm text-destructive"
        >
          {error}
        </p>
      ) : null}
      {item.status === 'ACTIVE' &&
      credits.remaining > 0 &&
      (!expiry || expiry > now) ? (
        <div className="mt-5">
          <Link
            href={`/admin/appointments/new?customerPackageId=${item.id}`}
            className="inline-flex min-h-11 items-center rounded-xl bg-primary px-4 py-2 font-medium text-primary-foreground"
          >
            Planifier une séance
          </Link>
        </div>
      ) : null}
      <section className="mt-5 rounded-2xl border bg-card p-5">
        <h2 className="font-semibold">Paiement sur place</h2>
        <p className="mt-1 text-sm text-muted-foreground">
          Modalité globale convenue avec la personne. Elle n’attribue pas un
          montant à chaque rendez-vous.
        </p>
        <form
          key={item.installmentCount}
          action={formData =>
            run(() =>
              updateCustomerPackageInstallments(
                item.id,
                Number(formData.get('installmentCount')),
              ),
            )
          }
          className="mt-3 flex flex-wrap gap-2"
        >
          <select
            name="installmentCount"
            defaultValue={String(item.installmentCount)}
            className="min-h-11 rounded-xl border bg-background px-3"
          >
            <option value="1">En une fois</option>
            <option value="2">En 2 fois</option>
            <option value="3">En 3 fois</option>
          </select>
          <button type="submit" className="rounded-xl border px-4">
            Enregistrer
          </button>
        </form>
      </section>
      <section className="mt-5 rounded-2xl border bg-card p-5">
        <h2 className="font-semibold">Validité</h2>
        <p className="mt-2 text-sm text-muted-foreground">
          {expiry
            ? `Jusqu’au ${getLocalDateKey(expiry)}`
            : 'Commencera au premier rendez-vous.'}
        </p>
        {item.status === 'ACTIVE' && expiry ? (
          <form
            action={formData =>
              run(() =>
                extendCustomerPackage(
                  item.id,
                  String(formData.get('expiresOn') ?? ''),
                ),
              )
            }
            className="mt-3 flex flex-wrap gap-2"
          >
            <input
              type="date"
              name="expiresOn"
              required
              min={addLocalDays(getLocalDateKey(expiry), 1)}
              className="min-h-11 rounded-xl border bg-background px-3"
            />
            <button type="submit" className="rounded-xl border px-4">
              Prolonger
            </button>
          </form>
        ) : null}
      </section>
      <section className="mt-4 rounded-2xl border bg-card p-5">
        <h2 className="font-semibold">Séances</h2>
        <div className="mt-3 space-y-2">
          {item.sessions.map(session => (
            <article key={session.id} className="rounded-xl border p-3">
              <p className="font-medium">
                {session.appointment.serviceNameSnapshot}
              </p>
              <p className="text-sm text-muted-foreground">
                {formatAppointmentDate(new Date(session.appointment.startsAt))}{' '}
                · {appointmentStatusLabels[session.appointment.status]}
              </p>
              {session.creditState === 'DECISION_REQUIRED' ? (
                <div className="mt-3 flex gap-2">
                  <button
                    type="button"
                    onClick={() =>
                      run(() => decidePackageCredit(session.id, 'COUNTED'))
                    }
                    className="rounded-lg border px-3 py-2 text-sm"
                  >
                    Compter cette séance
                  </button>
                  <button
                    type="button"
                    onClick={() =>
                      run(() => decidePackageCredit(session.id, 'RETURNED'))
                    }
                    className="rounded-lg border px-3 py-2 text-sm"
                  >
                    Rendre cette séance
                  </button>
                </div>
              ) : (
                <p className="mt-1 text-xs text-muted-foreground">
                  {session.creditState === 'RETURNED'
                    ? 'Séance rendue'
                    : 'Crédit compté'}
                </p>
              )}
              {session.appointment.status === 'CONFIRMED' &&
              new Date(session.appointment.startsAt) > now ? (
                <form
                  action={() =>
                    run(() => detachAppointmentFromPackage(session.id))
                  }
                  className="mt-3"
                >
                  <button
                    type="submit"
                    className="rounded-lg border px-3 py-2 text-sm"
                  >
                    Détacher du forfait
                  </button>
                </form>
              ) : null}
            </article>
          ))}
        </div>
      </section>
      {item.status === 'ACTIVE' &&
      credits.remaining > 0 &&
      candidates.length > 0 ? (
        <section className="mt-4 rounded-2xl border bg-card p-5">
          <h2 className="font-semibold">Rattacher des rendez-vous</h2>
          <p className="mt-1 text-sm text-muted-foreground">
            Vous pouvez en choisir plusieurs d’une même série.
          </p>
          <form
            action={formData =>
              run(() =>
                attachAppointmentsToPackage(
                  item.id,
                  formData.getAll('appointmentId').map(String),
                ),
              )
            }
            className="mt-3 space-y-2"
          >
            {candidates.map(appointment => (
              <label
                key={appointment.id}
                className="flex cursor-pointer items-center gap-3 rounded-xl border p-3"
              >
                <input
                  type="checkbox"
                  name="appointmentId"
                  value={appointment.id}
                />
                <span className="text-sm">
                  {appointment.serviceNameSnapshot}
                  <span className="block text-xs text-muted-foreground">
                    {formatAppointmentDate(new Date(appointment.startsAt))}
                  </span>
                </span>
              </label>
            ))}
            <button
              type="submit"
              className="rounded-lg border px-3 py-2 text-sm"
            >
              Rattacher la sélection
            </button>
          </form>
        </section>
      ) : null}
      {item.status === 'ACTIVE' ? (
        <section className="mt-4 rounded-2xl border border-destructive/30 bg-card p-5">
          <h2 className="font-semibold">Annuler ce forfait</h2>
          <p className="mt-2 text-sm text-muted-foreground">
            {hasFutureAppointment
              ? 'Annulez ou détachez d’abord les rendez-vous à venir.'
              : hasPendingDecision
                ? 'Décidez d’abord si la séance annulée ou manquée doit être comptée.'
                : 'Cette action ferme le forfait. Son historique reste consultable.'}
          </p>
          <form
            action={() => run(() => cancelCustomerPackage(item.id))}
            className="mt-3"
          >
            <button
              type="submit"
              disabled={hasFutureAppointment || hasPendingDecision}
              className="rounded-xl border border-destructive/40 px-4 py-2 text-destructive disabled:opacity-50"
            >
              Annuler le forfait
            </button>
          </form>
        </section>
      ) : null}
    </AdminPage>
  )
}

export default CustomerPackageScreen
