import {
  ADMIN_PAGE_WIDTH,
  ADMIN_WIDE_WIDTH,
} from '@/components/admin/admin-page'
import { Skeleton, skeletonKeys } from '@/components/ui/skeleton'
import { MAIN_CONTENT_ID } from '@/components/ui/skip-link'

const AgendaShape = () => (
  <>
    <Skeleton className="h-11 w-64" />
    <div className="mt-6 space-y-3 md:hidden">
      <Skeleton className="h-16" />
      {skeletonKeys(4).map(key => (
        <Skeleton key={key} className="h-20" />
      ))}
    </div>
    <div className="mt-6 hidden gap-1 md:grid md:grid-cols-7">
      {skeletonKeys(7).map(key => (
        <Skeleton key={key} className="h-[34rem]" />
      ))}
    </div>
  </>
)

const ListShape = () => (
  <>
    <Skeleton className="h-10 w-56" />
    <div className="mt-8 divide-y border-y">
      {skeletonKeys(6).map(key => (
        <div key={key} className="space-y-2 py-4">
          <Skeleton className="h-5 w-48" />
          <Skeleton className="h-4 w-32" />
        </div>
      ))}
    </div>
  </>
)

/** La forme de l'écran à venir, pour que rien ne saute quand il arrive. */
export const AdminSkeleton = ({
  variant,
}: Readonly<{ variant: 'agenda' | 'list' }>) => (
  <main
    id={MAIN_CONTENT_ID}
    className={`mx-auto min-h-screen w-full min-w-0 px-4 py-6 sm:px-8 sm:py-8 ${variant === 'agenda' ? ADMIN_WIDE_WIDTH : ADMIN_PAGE_WIDTH}`}
  >
    <p role="status" className="sr-only">
      Chargement…
    </p>
    {variant === 'agenda' ? <AgendaShape /> : <ListShape />}
  </main>
)
