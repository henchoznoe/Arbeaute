import { type ClientLoaderFunctionArgs, useLoaderData } from 'react-router'
import { PublicShell } from '@/components/layout/public-shell'
import { PackagesShowcase } from '@/components/sections/packages-showcase'
import { loadCatalog } from '@/lib/catalog/catalog.server'
import { liveOr } from '@/lib/catalog/live-catalog'
import type { PublicCatalog } from '@/lib/catalog/types'
import { createPageMetadata } from '@/lib/config/seo'

export const meta = () =>
  createPageMetadata({
    title: 'Forfaits de soins à Bulle',
    description:
      'Découvrez les forfaits de plusieurs séances proposés par Arbeauté à Bulle, réservables en ligne et payables sur place.',
    path: '/forfaits',
  })

const pick = ({ packages }: PublicCatalog) => ({ packages })

export const loader = async () => pick(await loadCatalog())

export const clientLoader = ({
  serverLoader,
}: ClientLoaderFunctionArgs): Promise<ReturnType<typeof pick>> =>
  liveOr(pick, () => serverLoader<typeof loader>())
clientLoader.hydrate = true as const

const PackagesPage = () => {
  const { packages } = useLoaderData<typeof loader>()
  return (
    <PublicShell>
      <section className="px-5 pt-28 pb-6 sm:px-8 md:pt-36 lg:px-6">
        <div className="mx-auto max-w-6xl">
          <h1 className="font-heading text-display">Forfaits</h1>
          <p className="mt-4 max-w-xl text-lg leading-relaxed text-muted-foreground">
            Vous choisissez d’abord la date de la première séance. Les suivantes
            se réservent quand vous voulez, dans « Mes rendez-vous ».
          </p>
        </div>
      </section>
      <PackagesShowcase packages={packages} />
    </PublicShell>
  )
}

export default PackagesPage
