import { useState } from 'react'
import { useLoaderData } from 'react-router'
import { AdminPage, AdminPageHeader } from '@/components/admin/admin-page'
import { Link } from '@/components/ui/link'
import { decidePackageCredit } from '@/lib/actions/admin-customers'
import { useRefresh } from '@/lib/api/refresh'
import { formatAppointmentDate } from '@/lib/reservation/time'
import type { PackageCreditsResponse } from '@/pages/admin/package-credits'

const PackageCreditsScreen = () => {
  const { sessions } = useLoaderData<PackageCreditsResponse>()
  const router = useRefresh()
  const [error, setError] = useState<string | null>(null)

  const decide = async (
    sessionId: string,
    decision: 'COUNTED' | 'RETURNED',
  ) => {
    const result = await decidePackageCredit(sessionId, decision)
    setError(result.ok ? null : result.message)
    if (result.ok) router.refresh()
  }

  return (
    <AdminPage>
      <AdminPageHeader
        backHref="/admin/a-traiter"
        backLabel="À traiter"
        title="Séances de forfait à décider"
        description="Une annulation ou une absence ne change jamais le solde sans votre choix."
      />
      {error ? (
        <p
          role="alert"
          className="mt-4 rounded-2xl border border-destructive/30 bg-destructive/10 p-4 text-sm text-destructive"
        >
          {error}
        </p>
      ) : null}
      <div className="mt-5 space-y-3">
        {sessions.map(session => (
          <article key={session.id} className="rounded-2xl border bg-card p-4">
            <Link
              href={`/admin/customer-packages/${session.customerPackageId}`}
              className="font-semibold hover:underline"
            >
              {session.packageNameSnapshot}
            </Link>
            <p className="mt-1 text-sm text-muted-foreground">
              {session.customerFirstName} {session.customerLastName} ·{' '}
              {session.serviceNameSnapshot} ·{' '}
              {formatAppointmentDate(new Date(session.startsAt))}
            </p>
            <div className="mt-4 flex flex-wrap gap-2">
              <button
                type="button"
                onClick={() => decide(session.id, 'COUNTED')}
                className="rounded-xl border px-4 py-2"
              >
                Compter cette séance
              </button>
              <button
                type="button"
                onClick={() => decide(session.id, 'RETURNED')}
                className="rounded-xl border px-4 py-2"
              >
                Rendre cette séance
              </button>
            </div>
          </article>
        ))}
        {sessions.length === 0 ? (
          <p className="rounded-2xl border bg-card p-5 text-muted-foreground">
            Aucune séance à décider.
          </p>
        ) : null}
      </div>
    </AdminPage>
  )
}

export default PackageCreditsScreen
