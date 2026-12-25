import { type ClientLoaderFunctionArgs, useLoaderData } from 'react-router'
import { PublicShell } from '@/components/layout/public-shell'
import { CategoryIndex } from '@/components/sections/category-index'
import { GoogleReviews } from '@/components/sections/google-reviews'
import { Hero } from '@/components/sections/hero'
import { PackagesShowcase } from '@/components/sections/packages-showcase'
import { VeraRecommendation } from '@/components/sections/vera-recommendation'
import { JsonLd } from '@/components/seo/json-ld'
import { Link } from '@/components/ui/link'
import { loadCatalog } from '@/lib/catalog/catalog.server'
import { liveOr } from '@/lib/catalog/live-catalog'
import type { PublicCatalog } from '@/lib/catalog/types'
import { createPageMetadata, createWebsiteJsonLd } from '@/lib/config/seo'
import { siteConfig } from '@/lib/config/site'
import { bio, contact } from '@/lib/constants/contact'

const pick = ({ categories, packages }: PublicCatalog) => ({
  categories,
  packages,
})

export const loader = async () => pick(await loadCatalog())

export const clientLoader = ({
  serverLoader,
}: ClientLoaderFunctionArgs): Promise<ReturnType<typeof pick>> =>
  liveOr(pick, () => serverLoader<typeof loader>())
clientLoader.hydrate = true as const

export const meta = () =>
  createPageMetadata({
    title: 'Institut de beauté à Bulle',
    description: siteConfig.description,
    path: '/',
  })

const Page = () => {
  const { categories, packages } = useLoaderData<typeof loader>()
  return (
    <PublicShell>
      <JsonLd data={createWebsiteJsonLd()} />
      <Hero />
      <CategoryIndex categories={categories} />

      <section className="px-5 pb-16 sm:px-8 md:pb-24 lg:px-6">
        <figure className="mx-auto max-w-6xl border-t pt-12 md:grid md:grid-cols-[1fr_2.4fr] md:gap-12 md:pt-16">
          <figcaption>
            <span className="block font-heading text-2xl">{contact.owner}</span>
            <span className="mt-1 block text-muted-foreground">
              Esthéticienne diplômée
            </span>
          </figcaption>
          <div className="mt-6 md:mt-0">
            <blockquote className="font-heading text-xl leading-relaxed text-pretty md:text-2xl md:leading-relaxed">
              « {bio} »
            </blockquote>
            <Link
              href="/institut"
              className="mt-4 inline-flex min-h-11 items-center font-medium underline decoration-foreground/30 underline-offset-6 hover:decoration-foreground"
            >
              Découvrir l’institut
            </Link>
          </div>
        </figure>
      </section>

      <GoogleReviews />
      <PackagesShowcase packages={packages} compact />
      <VeraRecommendation />
    </PublicShell>
  )
}

export default Page
