import { type ClientLoaderFunctionArgs, useLoaderData } from 'react-router'
import { PublicShell } from '@/components/layout/public-shell'
import { ServiceCatalog } from '@/components/sections/service-catalog'
import { Button } from '@/components/ui/button'
import { loadCatalog } from '@/lib/catalog/catalog.server'
import { liveOr } from '@/lib/catalog/live-catalog'
import type { PublicCatalog } from '@/lib/catalog/types'
import { createPageMetadata } from '@/lib/config/seo'
import { contact } from '@/lib/constants/contact'

export const meta = () =>
  createPageMetadata({
    title: 'Prestations et prix à Bulle',
    description:
      'Épilation laser, soins du visage, onglerie, microblading, endosphères : toutes les prestations de l’institut Arbeauté à Bulle, avec leurs tarifs et leurs durées.',
    path: '/prestations',
  })

const pick = ({ categories }: PublicCatalog) => ({ categories })

export const loader = async () => pick(await loadCatalog())

export const clientLoader = ({
  serverLoader,
}: ClientLoaderFunctionArgs): Promise<ReturnType<typeof pick>> =>
  liveOr(pick, () => serverLoader<typeof loader>())
clientLoader.hydrate = true as const

const ServicesPage = () => {
  const { categories } = useLoaderData<typeof loader>()

  return (
    <PublicShell>
      <section className="px-5 pt-28 pb-20 sm:px-8 md:pt-36 md:pb-28 lg:px-6">
        <div className="mx-auto max-w-6xl">
          <h1 className="font-heading text-display">Prestations et prix</h1>
          <p className="mt-4 mb-8 max-w-xl text-lg leading-relaxed text-muted-foreground">
            Ouvrez un soin pour savoir comment il se passe et comment vous y
            préparer.
          </p>
          <ServiceCatalog categories={categories} />
        </div>
      </section>

      <section className="bg-brand-soft px-5 py-14 sm:px-8 md:py-20 lg:px-6">
        <div className="mx-auto max-w-6xl">
          <h2 className="font-heading text-title">
            Vous hésitez entre deux soins ?
          </h2>
          <p className="mt-3 max-w-xl text-lg leading-relaxed">
            Appelez Arzu, elle vous dira lequel vous convient.
          </p>
          <Button asChild size="lg" className="mt-6">
            <a href={`tel:${contact.phoneRaw}`} data-attr="appeler-prestations">
              {contact.phone}
            </a>
          </Button>
        </div>
      </section>
    </PublicShell>
  )
}

export default ServicesPage
