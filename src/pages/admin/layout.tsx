import { TriangleAlert } from 'lucide-react'
import { Suspense } from 'react'
import {
  type ClientLoaderFunctionArgs,
  isRouteErrorResponse,
  Outlet,
  useLoaderData,
  useRouteError,
} from 'react-router'
import { AdminFocusRefresh } from '@/components/admin/admin-focus-refresh'
import { AdminHead } from '@/components/admin/admin-head'
import {
  AdminContent,
  AdminNavigation,
} from '@/components/admin/admin-navigation'
import { AdminSkeleton } from '@/components/admin/admin-skeleton'
import { Button } from '@/components/ui/button'
import { ErrorScreen } from '@/components/ui/error-screen'
import { Link } from '@/components/ui/link'
import { Skeleton, skeletonKeys } from '@/components/ui/skeleton'
import { adminGet } from '@/lib/api/admin'
import { contact } from '@/lib/constants/contact'
import AdminNotFound from '@/screens/admin/not-found'

interface AdminSession {
  today: string
  attention: { totalCount: number }
}

/**
 * Chaque écran de l'administration passe d'abord par ici : sans session, la
 * lecture renvoie vers la connexion (le rôle de `proxy.ts`). La page de
 * connexion, elle, se charge sans rien demander à l'API.
 */
export const clientLoader = async ({ request }: ClientLoaderFunctionArgs) => {
  if (new URL(request.url).pathname === '/admin/login') return null
  return adminGet<AdminSession>('/api/admin/session')
}

/**
 * Relue à chaque navigation, et pas seulement quand l'adresse de la coquille
 * change : après la connexion, la navigation doit apparaître, et le compteur
 * « À traiter » suit ce qu'Arzu vient de faire.
 */
export const shouldRevalidate = () => true

/** Réserve les deux repères sans révéler de lien avant le contrôle de session. */
const AdminNavigationFallback = () => (
  <>
    <header className="min-h-14 border-b px-4 sm:min-h-16 sm:px-8">
      <div className="mx-auto flex min-h-14 max-w-7xl items-center justify-between sm:min-h-16">
        <Skeleton className="h-5 w-32" />
        <Skeleton className="h-11 w-24 rounded-lg" />
      </div>
    </header>
    <div className="fixed inset-x-0 bottom-0 z-50 border-t bg-background px-1 pb-[env(safe-area-inset-bottom)] md:hidden">
      <div className="mx-auto grid min-h-[4.25rem] max-w-lg grid-cols-5 items-center gap-2 px-2">
        {skeletonKeys(5).map(key => (
          <Skeleton key={key} className="mx-auto h-8 w-10 rounded-full" />
        ))}
      </div>
    </div>
  </>
)

export const HydrateFallback = () => (
  <div className="min-h-screen bg-background">
    <AdminNavigationFallback />
    <AdminSkeleton variant="agenda" />
  </div>
)

const AttentionBadge = ({ totalCount }: Readonly<{ totalCount: number }>) => {
  if (totalCount <= 0) return null
  const label = totalCount > 99 ? '99+' : totalCount.toString()
  return (
    <span className="absolute -right-1 -top-1 grid min-h-4 min-w-4 place-items-center rounded-full bg-brand-strong px-1 text-2xs font-bold leading-none text-ink-light ring-2 ring-background">
      <span aria-hidden="true">{label}</span>
      <span className="sr-only">
        {totalCount} chose{totalCount > 1 ? 's' : ''} à traiter
      </span>
    </span>
  )
}

const AdminLayout = () => {
  const session = useLoaderData<typeof clientLoader>()
  return (
    <div className="min-h-screen bg-background">
      <AdminHead />
      {session ? (
        <>
          <AdminFocusRefresh />
          <AdminNavigation
            attentionBadge={
              <AttentionBadge totalCount={session.attention.totalCount} />
            }
          />
        </>
      ) : null}
      <AdminContent>
        {/* L'écran se charge avec les données : cette attente est brève. */}
        <Suspense fallback={<AdminSkeleton variant="list" />}>
          <Outlet />
        </Suspense>
      </AdminContent>
    </div>
  )
}

export default AdminLayout

/**
 * Ce que voit Arzu quand un écran de l'administration ne peut pas se charger.
 * Le retour est nommé, et la consigne dit ce qui a été enregistré — rien.
 */
export function ErrorBoundary() {
  const error = useRouteError()
  if (isRouteErrorResponse(error) && error.status === 404)
    return <AdminNotFound />
  return (
    <ErrorScreen
      icon={TriangleAlert}
      eyebrow="Administration"
      title="Cette action n’a pas abouti"
      description="Rien n’a été enregistré. Réessayez : si l’écran revient, prévenez Noé en lui disant ce que vous étiez en train de faire."
      actions={
        <>
          <Button type="button" onClick={() => window.location.reload()}>
            Réessayer
          </Button>
          <Button asChild variant="outline">
            <Link href="/admin">Revenir à l’agenda</Link>
          </Button>
          <Button asChild variant="ghost">
            <a href={`mailto:${contact.email}`}>Écrire à l’institut</a>
          </Button>
        </>
      }
    />
  )
}
