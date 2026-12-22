import { useLoaderData } from 'react-router'
import { ActivityList } from '@/components/admin/activity-list'
import { AdminPage, AdminPageHeader } from '@/components/admin/admin-page'
import { Button } from '@/components/ui/button'
import { EmptyState } from '@/components/ui/empty-state'
import { Link } from '@/components/ui/link'
import { activityTopics, describeActivity } from '@/lib/admin/activity'
import { cn } from '@/lib/utils/cn'
import type { ActivityResponse } from '@/pages/admin/activity'

const ActivityScreen = () => {
  const { topic, rows, page, totalPages } = useLoaderData<ActivityResponse>()
  const pageHref = (target: number) =>
    `/admin/activity?topic=${topic}&page=${target}`

  return (
    <AdminPage>
      <AdminPageHeader
        backHref="/admin/settings"
        backLabel="Réglages"
        title="Historique"
        description="Ce qui a été réservé ou changé, du plus récent au plus ancien"
      />
      <nav aria-label="Trier par sujet" className="mt-6 flex flex-wrap gap-2">
        {Object.entries(activityTopics).map(([key, label]) => (
          <Link
            key={key}
            href={`/admin/activity?topic=${key}`}
            aria-current={topic === key ? 'page' : undefined}
            className={cn(
              'inline-flex min-h-11 items-center rounded-lg border px-4 font-medium transition-colors',
              topic === key
                ? 'border-primary bg-brand-soft'
                : 'border-input bg-card hover:bg-muted',
            )}
          >
            {label}
          </Link>
        ))}
      </nav>
      {rows.length ? (
        <ActivityList activities={rows.map(describeActivity)} />
      ) : (
        <EmptyState title="Rien pour le moment" className="mt-6" />
      )}
      {totalPages > 1 ? (
        <nav
          aria-label="Pages de l’historique"
          className="mt-8 flex items-center justify-between gap-3"
        >
          {page > 1 ? (
            <Button asChild variant="outline">
              <Link href={pageHref(page - 1)}>Plus récent</Link>
            </Button>
          ) : (
            <span />
          )}
          <span className="text-muted-foreground tabular-nums">
            {page} sur {totalPages}
          </span>
          {page < totalPages ? (
            <Button asChild variant="outline">
              <Link href={pageHref(page + 1)}>Plus ancien</Link>
            </Button>
          ) : (
            <span />
          )}
        </nav>
      ) : null}
    </AdminPage>
  )
}

export default ActivityScreen
