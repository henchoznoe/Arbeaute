import { useLoaderData } from 'react-router'
import { ActivityList } from '@/components/admin/activity-list'
import { AdminPage, AdminPageHeader } from '@/components/admin/admin-page'
import { FilterLinks } from '@/components/admin/filter-links'
import { PageNav } from '@/components/admin/page-nav'
import { EmptyState } from '@/components/ui/empty-state'
import { activityTopics, describeActivity } from '@/lib/admin/activity'
import { filterHref } from '@/lib/admin/filters'
import type { ActivityResponse } from '@/pages/admin/activity'

const ActivityScreen = () => {
  const { topic, rows, page, totalPages } = useLoaderData<ActivityResponse>()

  return (
    <AdminPage>
      <AdminPageHeader
        backHref="/admin/settings"
        backLabel="Réglages"
        title="Historique"
        description="Ce qui a été réservé ou changé, du plus récent au plus ancien"
      />
      <FilterLinks
        label="Trier par sujet"
        options={activityTopics}
        current={topic}
        href={key => filterHref('/admin/activity', {}, { topic: key })}
      />
      {rows.length ? (
        <ActivityList activities={rows.map(describeActivity)} />
      ) : (
        <EmptyState title="Rien pour le moment" className="mt-6" />
      )}
      <PageNav
        label="Pages de l’historique"
        page={page}
        totalPages={totalPages}
        href={target =>
          filterHref('/admin/activity', { topic }, { page: String(target) })
        }
      />
    </AdminPage>
  )
}

export default ActivityScreen
