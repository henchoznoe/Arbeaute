import { Activity, ChevronLeft, ChevronRight } from 'lucide-react'
import { useLoaderData } from 'react-router'
import { ActivityList } from '@/components/admin/activity-list'
import { AdminPage, AdminPageHeader } from '@/components/admin/admin-page'
import { Button } from '@/components/ui/button'
import { Link } from '@/components/ui/link'
import { activityTopics, describeActivity } from '@/lib/admin/activity'
import type { ActivityResponse } from '@/pages/admin/activity'

const ActivityScreen = () => {
  const { topic, rows, page, totalPages, totalCount } =
    useLoaderData<ActivityResponse>()
  return (
    <AdminPage>
      <AdminPageHeader
        backHref="/admin"
        backLabel="Agenda"
        title="Activité"
        icon={Activity}
        description={`${totalCount} événement${totalCount > 1 ? 's' : ''} · Réservations et changements au même endroit`}
      />
      <nav
        aria-label="Filtrer l’activité par sujet"
        className="mt-5 flex flex-wrap gap-2"
      >
        {Object.entries(activityTopics).map(([key, label]) => (
          <Button
            key={key}
            asChild
            variant={topic === key ? 'default' : 'outline'}
          >
            <Link
              href={`/admin/activity?topic=${key}`}
              aria-current={topic === key ? 'page' : undefined}
            >
              {label}
            </Link>
          </Button>
        ))}
      </nav>
      <section className="mt-5" aria-label="Historique de l’activité">
        <ActivityList activities={rows.map(describeActivity)} />
      </section>
      {totalPages > 1 ? (
        <>
          <nav
            aria-label="Pagination de l’activité"
            className="mt-5 grid grid-cols-2 gap-3"
          >
            {page > 1 ? (
              <Button asChild variant="outline">
                <Link href={`/admin/activity?topic=${topic}&page=${page - 1}`}>
                  <ChevronLeft className="size-4" /> Précédent
                </Link>
              </Button>
            ) : (
              <span />
            )}
            {page < totalPages ? (
              <Button asChild variant="outline">
                <Link href={`/admin/activity?topic=${topic}&page=${page + 1}`}>
                  Suivant <ChevronRight className="size-4" />
                </Link>
              </Button>
            ) : null}
          </nav>
          <p className="mt-3 text-center text-xs text-muted-foreground">
            Page {page} sur {totalPages}
          </p>
        </>
      ) : null}
    </AdminPage>
  )
}

export default ActivityScreen
