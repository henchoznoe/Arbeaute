import { useEffect, useState } from 'react'
import { useLoaderData } from 'react-router'
import { SiteHeader } from '@/components/layout/site-header'
import { ReservationEntry } from '@/components/reservation/reservation-entry'
import { Link } from '@/components/ui/link'
import { Skeleton, skeletonKeys } from '@/components/ui/skeleton'
import { MAIN_CONTENT_ID } from '@/components/ui/skip-link'
import { apiGet } from '@/lib/api/client'
import { loadCatalog } from '@/lib/catalog/catalog.server'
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
  const { bookableServices, packages, booking } = await loadCatalog()
  return { bookableServices, packages, booking }
}

type Catalog = Pick<PublicCatalog, 'bookableServices' | 'packages' | 'booking'>

/** Barre d'étapes puis cartes de prestation : la première vue du tunnel. */
const WizardSkeleton = () => (
  <section className="mx-auto max-w-3xl">
    <p role="status" className="sr-only">
      Chargement des prestations…
    </p>
    <div className="mb-5 grid grid-cols-4 gap-1 sm:mb-8 sm:gap-2">
      {skeletonKeys(4).map(key => (
        <Skeleton key={key} className="h-14" />
      ))}
    </div>
    {skeletonKeys(2).map(key => (
      <div key={key} className="mt-8 first:mt-0">
        <Skeleton className="h-7 w-40" />
        <div className="mt-3 grid gap-3 sm:grid-cols-2">
          {skeletonKeys(4).map(cardKey => (
            <Skeleton key={cardKey} className="h-36 rounded-2xl" />
          ))}
        </div>
      </div>
    ))}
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
    BookableCustomerPackage[] | null
  >(null)

  useEffect(() => {
    let active = true
    void Promise.all([
      apiGet<PublicCatalog>('/api/public/catalog'),
      apiGet<{ packages: BookableCustomerPackage[] }>('/api/me/packages'),
    ]).then(([fresh, mine]) => {
      if (!active) return
      if (fresh) setCatalog(fresh)
      setCustomerPackages(mine?.packages ?? null)
      setReady(true)
    })
    return () => {
      active = false
    }
  }, [])

  const { bookableServices, packages, booking } = catalog

  return (
    <>
      <SiteHeader
        actions={
          <Link
            href="/mes-rendez-vous"
            className="text-sm font-medium whitespace-nowrap underline underline-offset-4"
          >
            Mes rendez-vous
          </Link>
        }
      />
      <main
        id={MAIN_CONTENT_ID}
        className="min-h-screen px-5 pt-24 pb-8 sm:px-8 sm:pt-28 sm:pb-12"
      >
        <div className="mx-auto mb-9 max-w-3xl">
          <p className="text-sm font-semibold tracking-widest text-brand uppercase">
            Réservation en ligne
          </p>
          <h1 className="mt-2 font-heading text-title font-bold">
            Prendre rendez-vous
          </h1>
          <p className="mt-3 text-muted-foreground">
            Choisissez votre soin et une heure disponible. Une réservation est
            confirmée immédiatement à l’écran
            {booking.emailsEnabled ? ', puis par e-mail' : null}. Les heures
            proposées « sur demande » doivent d’abord être acceptées par Arzu.
          </p>
        </div>
        {ready ? (
          <ReservationEntry
            services={bookableServices.filter(
              service =>
                !service.realdealsOnly ||
                acceptsRealdealsOn(service.realdealsValidUntil, booking.min),
            )}
            packages={packages}
            customerPackages={customerPackages ?? []}
            customerAuthenticated={customerPackages !== null}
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
