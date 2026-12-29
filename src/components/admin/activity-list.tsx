import { rowListClass } from '@/components/admin/admin-page'
import { Link } from '@/components/ui/link'
import type { ActivityItem } from '@/lib/admin/activity'
import {
  formatLongDate,
  formatSlotTime,
  getLocalDateKey,
} from '@/lib/reservation/time'
import { capitalizeFirst } from '@/lib/utils/format'

export const ActivityList = ({
  activities,
}: Readonly<{ activities: ActivityItem[] }>) => {
  // Regroupement par jour, sans `Map.groupBy` : trop récent pour les
  // navigateurs encore installés sur certains téléphones.
  const groups = new Map<string, ActivityItem[]>()
  for (const activity of activities) {
    const key = getLocalDateKey(activity.createdAt)
    groups.set(key, [...(groups.get(key) ?? []), activity])
  }
  return [...groups].map(([date, items]) => (
    <section key={date} className="mt-8">
      <h2 className="font-heading text-2xl">
        {capitalizeFirst(formatLongDate(items[0].createdAt))}
      </h2>
      <ol className={`mt-3 ${rowListClass}`}>
        {items.map(activity => (
          <li key={activity.id} className="flex gap-4 py-4">
            <time
              dateTime={activity.createdAt.toISOString()}
              className="w-12 shrink-0 text-muted-foreground tabular-nums"
            >
              {formatSlotTime(activity.createdAt)}
            </time>
            <div className="min-w-0 flex-1">
              <p className="font-medium">
                {activity.title}
                {activity.actor ? (
                  <span className="font-normal text-muted-foreground">
                    , {activity.actor === 'le site' ? 'depuis' : 'par'}{' '}
                    {activity.actor}
                  </span>
                ) : null}
              </p>
              <p className="wrap-anywhere">
                {activity.href ? (
                  <Link
                    href={activity.href}
                    className="underline decoration-primary/35 underline-offset-5 hover:decoration-primary"
                  >
                    {activity.subject}
                  </Link>
                ) : (
                  activity.subject
                )}
              </p>
              {activity.details.length ? (
                <ul className="mt-1 text-sm leading-relaxed text-muted-foreground">
                  {activity.details.map(detail => (
                    <li key={detail} className="wrap-anywhere">
                      {detail}
                    </li>
                  ))}
                </ul>
              ) : null}
            </div>
          </li>
        ))}
      </ol>
    </section>
  ))
}
