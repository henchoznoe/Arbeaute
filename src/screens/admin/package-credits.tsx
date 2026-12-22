import { useState } from 'react'
import { useLoaderData } from 'react-router'
import { AdminPage, AdminPageHeader } from '@/components/admin/admin-page'
import { PackageCreditChoice } from '@/components/admin/package-credit-choice'
import { ErrorNote } from '@/components/reservation/wizard-parts'
import { Button } from '@/components/ui/button'
import { EmptyState } from '@/components/ui/empty-state'
import { Link } from '@/components/ui/link'
import { useRefresh } from '@/lib/api/refresh'
import { formatAppointmentDate } from '@/lib/reservation/time'
import type { PackageCreditsResponse } from '@/pages/admin/package-credits'

const PackageCreditsScreen = () => {
  const { sessions } = useLoaderData<PackageCreditsResponse>()
  const router = useRefresh()
  const [error, setError] = useState<string | null>(null)

  return (
    <AdminPage>
      <AdminPageHeader
        backHref="/admin"
        backLabel="Agenda"
        title="Séances à redonner ou non"
        description={
          sessions.length
            ? 'Ces séances de forfait n’ont pas eu lieu. Redonnée, une séance peut être reprise à une autre date.'
            : undefined
        }
      />
      {error ? <ErrorNote>{error}</ErrorNote> : null}
      {sessions.length ? (
        <ul className="mt-6 divide-y border-y">
          {sessions.map(session => (
            <li key={session.id} className="py-5">
              <h2 className="text-lg font-medium">
                {[session.customerFirstName, session.customerLastName]
                  .filter(Boolean)
                  .join(' ') || 'Sans nom'}
              </h2>
              <p>
                {session.serviceNameSnapshot}, le{' '}
                {formatAppointmentDate(new Date(session.startsAt))}
              </p>
              <p className="text-muted-foreground">
                <Link
                  href={`/admin/customer-packages/${session.customerPackageId}`}
                  className="underline decoration-primary/35 underline-offset-5 hover:decoration-primary"
                >
                  {session.packageNameSnapshot}
                </Link>
              </p>
              <PackageCreditChoice
                sessionId={session.id}
                onDone={result => {
                  setError(result.ok ? null : result.message)
                  if (result.ok) router.refresh()
                }}
              />
            </li>
          ))}
        </ul>
      ) : (
        <EmptyState
          className="mt-6"
          title="Plus aucune séance à décider"
          action={
            <Button asChild variant="outline">
              <Link href="/admin">Revenir à l’agenda</Link>
            </Button>
          }
        />
      )}
    </AdminPage>
  )
}

export default PackageCreditsScreen
