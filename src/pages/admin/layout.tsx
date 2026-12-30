import { Suspense, useEffect } from 'react'
import {
  type ClientLoaderFunctionArgs,
  isRouteErrorResponse,
  Outlet,
  useLoaderData,
} from 'react-router'
import { AdminFocusRefresh } from '@/components/admin/admin-focus-refresh'
import { AdminHead } from '@/components/admin/admin-head'
import {
  AdminContent,
  AdminNavigation,
} from '@/components/admin/admin-navigation'
import { AdminSkeleton } from '@/components/admin/admin-skeleton'
import { useReportedRouteError } from '@/components/analytics/use-reported-route-error'
import { Button } from '@/components/ui/button'
import { ErrorScreen } from '@/components/ui/error-screen'
import { Link } from '@/components/ui/link'
import type { AdminAccount } from '@/lib/admin/accounts'
import { markTeamDevice } from '@/lib/analytics'
import { adminGet } from '@/lib/api/admin'
import AdminNotFound from '@/screens/admin/not-found'

export interface AdminSession {
  account: AdminAccount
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
 * sur « Agenda » suit ce qu'Arzu vient de faire.
 */
export const shouldRevalidate = () => true

/** Réserve la place des repères sans montrer de lien avant le contrôle de session. */
const AdminNavigationFallback = () => (
  <>
    <div className="hidden h-16 border-b md:block" />
    <div className="fixed inset-x-0 bottom-0 z-50 h-[calc(4.5rem+env(safe-area-inset-bottom))] border-t bg-background md:hidden" />
  </>
)

export const HydrateFallback = () => (
  <div className="min-h-screen bg-background">
    <AdminNavigationFallback />
    <AdminSkeleton variant="agenda" />
  </div>
)

const AttentionBadge = ({ totalCount }: Readonly<{ totalCount: number }>) =>
  totalCount > 0 ? (
    <span className="absolute -top-1 -right-2 grid h-5 min-w-5 place-items-center rounded-full bg-primary px-1 text-xs leading-none font-medium text-primary-foreground ring-2 ring-background md:top-0 md:-right-5">
      <span aria-hidden="true">{totalCount > 99 ? '99+' : totalCount}</span>
      <span className="sr-only">
        , {totalCount} chose{totalCount > 1 ? 's' : ''} à régler
      </span>
    </span>
  ) : null

const AdminLayout = () => {
  const session = useLoaderData<typeof clientLoader>()
  // Pas sur la page de connexion : le pied de page public y mène tout le monde.
  const signedIn = session !== null
  useEffect(() => {
    if (signedIn) markTeamDevice()
  }, [signedIn])
  return (
    <div className="ph-no-capture min-h-screen bg-background">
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
  const error = useReportedRouteError()
  if (isRouteErrorResponse(error) && error.status === 404)
    return <AdminNotFound />
  return (
    <ErrorScreen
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
        </>
      }
    />
  )
}
