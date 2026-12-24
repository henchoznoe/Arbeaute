import { Form, useLoaderData } from 'react-router'
import { ActivityList } from '@/components/admin/activity-list'
import { AdminPage, AdminPageHeader } from '@/components/admin/admin-page'
import { FilterLinks } from '@/components/admin/filter-links'
import { PageNav } from '@/components/admin/page-nav'
import { Button } from '@/components/ui/button'
import { EmptyState } from '@/components/ui/empty-state'
import { FormField, formControlClass } from '@/components/ui/form-field'
import { Link } from '@/components/ui/link'
import {
  activityActors,
  activityTopics,
  describeActivity,
} from '@/lib/admin/activity'
import { filterHref } from '@/lib/admin/filters'
import type { ActivityResponse } from '@/pages/admin/activity'

const ActivityScreen = () => {
  const { topic, actor, q, from, to, rows, page, totalPages, totalCount } =
    useLoaderData<ActivityResponse>()
  const current = { topic, actor, q, from: from ?? '', to: to ?? '' }
  const href = (change: Record<string, string>) =>
    filterHref('/admin/activity', current, change)
  const filtered = href({}) !== '/admin/activity'

  return (
    <AdminPage>
      <AdminPageHeader
        backHref="/admin/settings"
        backLabel="Réglages"
        title="Historique"
        description="Ce qui a été réservé ou changé, du plus récent au plus ancien"
      />
      <Form
        method="get"
        role="search"
        className="mt-6 grid grid-cols-2 items-end gap-3 sm:grid-cols-[1fr_auto_auto_auto]"
      >
        {topic === 'all' ? null : (
          <input type="hidden" name="topic" value={topic} />
        )}
        {actor === 'all' ? null : (
          <input type="hidden" name="actor" value={actor} />
        )}
        <FormField
          controlId="activity-search"
          label="Chercher un client"
          className="col-span-2 sm:col-span-1"
        >
          <input
            // Suit l'adresse sans remonter le formulaire, qui perdrait le focus.
            key={q}
            id="activity-search"
            name="q"
            type="search"
            defaultValue={q}
            placeholder="Nom, téléphone ou e-mail"
            autoComplete="off"
            className={formControlClass}
          />
        </FormField>
        <FormField controlId="activity-from" label="Du">
          <input
            key={from}
            id="activity-from"
            name="from"
            type="date"
            defaultValue={from ?? ''}
            className={formControlClass}
          />
        </FormField>
        <FormField controlId="activity-to" label="Au">
          <input
            key={to}
            id="activity-to"
            name="to"
            type="date"
            defaultValue={to ?? ''}
            className={formControlClass}
          />
        </FormField>
        <Button
          type="submit"
          size="lg"
          variant="outline"
          className="col-span-2 sm:col-span-1"
        >
          Chercher
        </Button>
      </Form>
      <FilterLinks
        label="Trier par auteur"
        options={activityActors}
        current={actor}
        href={key => href({ actor: key })}
      />
      <FilterLinks
        label="Trier par sujet"
        options={activityTopics}
        current={topic}
        href={key => href({ topic: key })}
      />
      {filtered ? (
        <Link
          href="/admin/activity"
          className="mt-3 inline-flex min-h-11 items-center underline underline-offset-4"
        >
          Tout afficher
        </Link>
      ) : null}
      <p role="status" className="sr-only">
        {totalCount > 1 ? `${totalCount} lignes` : `${totalCount} ligne`}
      </p>
      {rows.length ? (
        <ActivityList activities={rows.map(describeActivity)} />
      ) : (
        <EmptyState
          title={filtered ? 'Rien ne correspond' : 'Rien pour le moment'}
          className="mt-6"
        />
      )}
      <PageNav
        label="Pages de l’historique"
        page={page}
        totalPages={totalPages}
        href={target => href({ page: String(target) })}
      />
    </AdminPage>
  )
}

export default ActivityScreen
