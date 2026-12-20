import {
  AlertTriangle,
  BadgeCheck,
  ChevronRight,
  Clock,
  Gift,
} from 'lucide-react'
import { useLoaderData } from 'react-router'
import { AdminPage, AdminPageHeader } from '@/components/admin/admin-page'
import { EmptyState } from '@/components/ui/empty-state'
import { Link } from '@/components/ui/link'
import type { AttentionResponse } from '@/pages/admin/attention'

const AttentionScreen = () => {
  const {
    pendingRequestCount,
    conflictGroupCount,
    conflictAppointmentCount,
    packageCreditCount,
    totalCount,
  } = useLoaderData<AttentionResponse>().attention

  return (
    <AdminPage>
      <AdminPageHeader
        backHref="/admin"
        backLabel="Agenda"
        title="À traiter"
        icon={BadgeCheck}
        description="Les demandes et les rendez-vous qui ont besoin de votre réponse."
      />

      {totalCount === 0 ? (
        <EmptyState
          className="mt-5"
          icon={<BadgeCheck className="size-5" />}
          title="Tout est en ordre"
          description="Aucune demande ni superposition ne demande votre attention."
        />
      ) : (
        <div className="mt-5 grid gap-3">
          {pendingRequestCount > 0 ? (
            <Link
              href="/admin/demandes"
              className="flex min-h-20 items-center gap-3 rounded-2xl border border-warning-line bg-warning-subtle p-4 transition hover:border-warning"
            >
              <span className="grid size-11 shrink-0 place-items-center rounded-full bg-warning-soft text-warning-strong">
                <Clock className="size-5" />
              </span>
              <span className="min-w-0">
                <span className="block font-semibold">
                  {pendingRequestCount === 1
                    ? 'Une demande attend votre réponse'
                    : `${pendingRequestCount} demandes attendent votre réponse`}
                </span>
                <span className="mt-1 block text-sm text-muted-foreground">
                  Acceptez une heure ou proposez-en une autre.
                </span>
              </span>
              <ChevronRight className="ml-auto size-5 shrink-0" />
            </Link>
          ) : null}

          {conflictGroupCount > 0 ? (
            <Link
              href="/admin/conflits"
              className="flex min-h-20 items-center gap-3 rounded-2xl border border-destructive/35 bg-destructive/5 p-4 transition hover:border-destructive"
            >
              <span className="grid size-11 shrink-0 place-items-center rounded-full bg-destructive/10 text-destructive">
                <AlertTriangle className="size-5" />
              </span>
              <span className="min-w-0">
                <span className="block font-semibold">
                  {conflictGroupCount === 1
                    ? 'Une superposition à vérifier'
                    : `${conflictGroupCount} superpositions à vérifier`}
                </span>
                <span className="mt-1 block text-sm text-muted-foreground">
                  {conflictAppointmentCount} rendez-vous concernés.
                </span>
              </span>
              <ChevronRight className="ml-auto size-5 shrink-0" />
            </Link>
          ) : null}
          {packageCreditCount > 0 ? (
            <Link
              href="/admin/packages/credits"
              className="flex min-h-20 items-center gap-3 rounded-2xl border border-warning-line bg-warning-subtle p-4 transition hover:border-warning"
            >
              <span className="grid size-11 shrink-0 place-items-center rounded-full bg-warning-soft text-warning-strong">
                <Gift className="size-5" />
              </span>
              <span>
                <span className="block font-semibold">
                  {packageCreditCount === 1
                    ? 'Une séance de forfait à décider'
                    : `${packageCreditCount} séances de forfait à décider`}
                </span>
                <span className="mt-1 block text-sm text-muted-foreground">
                  Comptez la séance ou rendez-la au forfait.
                </span>
              </span>
              <ChevronRight className="ml-auto size-5" />
            </Link>
          ) : null}
        </div>
      )}
    </AdminPage>
  )
}

export default AttentionScreen
