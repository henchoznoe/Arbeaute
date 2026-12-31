import { useCallback, useEffect, useState } from 'react'
import { useLoaderData } from 'react-router'
import { SiteHeader } from '@/components/layout/site-header'
import type { CustomerAccount } from '@/components/reservation/customer-fields'
import {
  type CustomerAccess,
  ReservationEntry,
} from '@/components/reservation/reservation-entry'
import { Link } from '@/components/ui/link'
import { Skeleton, skeletonKeys } from '@/components/ui/skeleton'
import { MAIN_CONTENT_ID } from '@/components/ui/skip-link'
import { apiRead } from '@/lib/api/client'
import { loadCatalog } from '@/lib/catalog/catalog.server'
import { readLiveCatalog } from '@/lib/catalog/live-catalog'
import type { PublicCatalog } from '@/lib/catalog/types'
import { createPageMetadata } from '@/lib/config/seo'
import type { BookableCustomerPackage } from '@/lib/packages/customer-packages'
import { acceptsRealdealsOn } from '@/lib/reservation/realdeals'

export const meta = () =>
  createPageMetadata({
    title: 'Prendre rendez-vous en ligne',
    description:
      'Choisissez votre soin esthétique à Bulle et une heure disponible. Les heures de dernière minute peuvent aussi être envoyées sur demande.',
    path: '/reservation',
  })

/** Le catalogue figé au build : de quoi afficher le tunnel sans attendre. */
export const loader = async () => {
  const { bookableServices, categories, packages, booking } =
    await loadCatalog()
  return {
    bookableServices,
    categories: categories.map(({ id, name }) => ({ id, name })),
    packages,
    booking,
  }
}

/**
 * Chaque étape est une entrée d'historique de cette même page : relire le
 * catalogue du build à chacune ferait échouer « Continuer » sans réseau.
 */
export const shouldRevalidate = () => false

type Catalog = Pick<
  PublicCatalog,
  'bookableServices' | 'packages' | 'booking'
> & { categories: { id: string; name: string }[] }

/** Le fil des étapes puis les familles : la première vue du parcours. */
const WizardSkeleton = () => (
  <section className="mx-auto max-w-2xl">
    <p role="status" className="sr-only">
      Chargement des soins…
    </p>
    <div className="flex h-14 justify-around">
      {skeletonKeys(4).map(key => (
        <Skeleton key={key} className="size-7 rounded-full" />
      ))}
    </div>
    <Skeleton className="mt-8 h-9 w-72 max-w-full sm:mt-10" />
    <div className="mt-6 grid grid-cols-3 gap-x-3 gap-y-6">
      {skeletonKeys(9).map(key => (
        <Skeleton key={key} className="h-32 rounded-xl sm:h-40" />
      ))}
    </div>
  </section>
)

/**
 * Le tunnel dépend de l'adresse (soin choisi, forfait), de la session et des
 * bornes du jour : il ne se rend qu'une fois dans le navigateur, comme le
 * contenu dynamique de la version Next.js derrière son squelette prérendu.
 *
 * Au chargement, le catalogue et les bornes sont relus depuis l'API : un prix
 * modifié ou un jour écoulé depuis le dernier build se voit tout de suite.
 */
const ReservationPage = () => {
  const built = useLoaderData<typeof loader>()
  const [catalog, setCatalog] = useState<Catalog>(built)
  const [ready, setReady] = useState(false)
  const [customerPackages, setCustomerPackages] = useState<
    BookableCustomerPackage[]
  >([])
  const [customerAccess, setCustomerAccess] =
    useState<CustomerAccess>('signed-out')
  const [account, setAccount] = useState<CustomerAccount | null>(null)

  const loadPackages = useCallback(async () => {
    const mine = await apiRead<{
      packages: BookableCustomerPackage[]
      /** Absent d'une API pas encore à jour, pendant le déploiement. */
      customer?: CustomerAccount
    }>('/api/me/packages')
    return () => {
      setCustomerPackages(mine.ok ? mine.data.packages : [])
      setAccount((mine.ok && mine.data.customer) || null)
      // Seul un 401 ferme la session : une panne ne redemande pas de code.
      setCustomerAccess(
        mine.ok
          ? 'open'
          : mine.status === 401
            ? 'signed-out'
            : mine.status === null
              ? 'offline'
              : 'down',
      )
    }
  }, [])

  useEffect(() => {
    let active = true
    void Promise.all([readLiveCatalog(), loadPackages()]).then(
      ([fresh, showPackages]) => {
        if (!active) return
        if (fresh) setCatalog(fresh)
        showPackages()
        setReady(true)
      },
    )
    return () => {
      active = false
    }
  }, [loadPackages])

  const { bookableServices, categories, packages, booking } = catalog

  return (
    <>
      <SiteHeader
        actions={
          <Link
            href="/mes-rendez-vous"
            className="inline-flex min-h-11 items-center text-right font-medium underline-offset-4 hover:underline"
          >
            Mes rendez-vous
          </Link>
        }
      />
      <main
        id={MAIN_CONTENT_ID}
        className="min-h-screen px-5 pt-22 pb-16 sm:px-8 md:pt-28"
      >
        <h1 className="sr-only">Prendre rendez-vous</h1>
        {ready ? (
          <ReservationEntry
            services={bookableServices.filter(
              service =>
                !service.realdealsOnly ||
                acceptsRealdealsOn(service.realdealsValidUntil, booking.min),
            )}
            categories={categories}
            packages={packages}
            customerPackages={customerPackages}
            account={account}
            customerAccess={customerAccess}
            onRetryPackages={async () => (await loadPackages())()}
            minDate={booking.min}
            maxDate={booking.max}
            customerChangeCutoffLabel={booking.customerChangeCutoffLabel}
          />
        ) : (
          <WizardSkeleton />
        )}
      </main>
    </>
  )
}

export default ReservationPage
