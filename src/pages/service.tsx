import { ChevronLeft } from 'lucide-react'
import {
  type ClientLoaderFunctionArgs,
  data,
  type LoaderFunctionArgs,
  type MetaArgs,
  useLoaderData,
} from 'react-router'
import { PublicShell } from '@/components/layout/public-shell'
import { NextFreeHour } from '@/components/reservation/next-free-hour'
import { FamilyPage } from '@/components/sections/family-page'
import { JsonLd } from '@/components/seo/json-ld'
import { Button } from '@/components/ui/button'
import { Image } from '@/components/ui/image'
import { Link } from '@/components/ui/link'
import { loadCatalog } from '@/lib/catalog/catalog.server'
import { familyContent } from '@/lib/catalog/family-content.server'
import { getCategoryIllustration } from '@/lib/catalog/illustration'
import { readLiveCatalog } from '@/lib/catalog/live-catalog'
import {
  buildServiceMetaDescription,
  buildServiceTitle,
  createServiceJsonLd,
  type FamilyPageData,
  findFamilyBySlug,
  findServiceBySlug,
  type ServicePageData,
} from '@/lib/catalog/service-page'
import { createPageMetadata } from '@/lib/config/seo'
import { contact } from '@/lib/constants/contact'
import { buildServiceReservationPath } from '@/lib/reservation/deep-link'
import {
  describeService,
  formatServiceLabel,
} from '@/lib/reservation/service-label'

/**
 * Une page par soin, et une par famille de soins : elles partagent leur forme
 * d'adresse, `/prestations/…`.
 *
 * Chaque adresse est prérendue depuis le catalogue figé au build
 * (react-router.config.ts), puis relue en direct. Une prestation ajoutée depuis
 * n'a pas encore sa page : l'API sert la coquille (`PublicPages.php`), et
 * `clientLoader` la remplit.
 */
export const loader = async ({
  params,
}: LoaderFunctionArgs): Promise<ServicePageData | FamilyPageData> => {
  const slug = params.slug ?? ''
  const { categories } = await loadCatalog()
  const service = findServiceBySlug(categories, slug)
  if (service) return service
  const family = findFamilyBySlug(categories, slug)
  if (!family) throw data(null, { status: 404 })
  return { family, content: familyContent[slug] ?? null }
}

export const clientLoader = async ({
  params,
  serverLoader,
}: ClientLoaderFunctionArgs): Promise<ServicePageData | FamilyPageData> => {
  const slug = params.slug ?? ''
  const catalog = await readLiveCatalog()
  if (!catalog) return serverLoader<typeof loader>()
  const service = findServiceBySlug(catalog.categories, slug)
  if (service) return service
  const family = findFamilyBySlug(catalog.categories, slug)
  if (!family) throw data(null, { status: 404 })
  // Les textes d'une famille restent hors du JavaScript : ils viennent de la
  // page prérendue. Une famille toute neuve n'en a pas.
  const built = await serverLoader<typeof loader>().catch(() => null)
  return {
    family,
    content: built && 'family' in built ? built.content : null,
  }
}
clientLoader.hydrate = true as const

export const meta = ({
  loaderData: found,
  params,
}: MetaArgs<typeof loader>) => {
  const slug = params.slug ?? ''
  if (!found)
    return createPageMetadata({
      title: 'Prestation introuvable',
      description: 'Cette prestation n’est plus proposée par l’institut.',
      path: `/prestations/${slug}`,
      index: false,
    })

  if ('family' in found)
    return createPageMetadata({
      title: found.content?.title ?? `${found.family.name} à Bulle`,
      description:
        found.content?.description ??
        `${found.family.name} à Bulle, chez ${contact.name} : ${found.family.description ?? 'soins, prix et durées.'}`,
      path: `/prestations/${slug}`,
    })

  const { service, category } = found
  const serviceLabel = formatServiceLabel(service.name, category.name)
  return createPageMetadata({
    title: buildServiceTitle(service, category),
    description: buildServiceMetaDescription(service, category),
    path: `/prestations/${slug}`,
    image: service.imageUrl
      ? {
          url: service.imageUrl,
          alt: `${serviceLabel} chez ${contact.name}`,
        }
      : undefined,
  })
}

const ServiceDetails = ({
  service,
  category,
  familyHref,
  siblings,
}: Readonly<ServicePageData>) => {
  const label = describeService(service, category.name)

  return (
    <PublicShell>
      <JsonLd data={createServiceJsonLd(service, category, familyHref)} />
      <article>
        <section className="px-5 pt-22 pb-14 sm:px-8 md:pt-28 md:pb-20 lg:px-6">
          <div className="mx-auto max-w-6xl">
            <Link
              href={familyHref ?? '/prestations'}
              viewTransition
              className="-ml-1 inline-flex min-h-11 items-center gap-1 text-muted-foreground underline-offset-4 hover:text-foreground hover:underline"
            >
              <ChevronLeft className="size-4" aria-hidden="true" />
              {familyHref ? category.name : 'Toutes les prestations'}
            </Link>

            <div className="mt-4 grid gap-8 md:mt-8 lg:grid-cols-2 lg:items-center lg:gap-16">
              <div>
                <h1>
                  {label.name === category.name ? null : (
                    <span className="mb-2 block text-lg text-muted-foreground">
                      {category.name}
                    </span>
                  )}
                  <span className="block font-heading text-display text-balance">
                    {label.name}
                  </span>
                </h1>
                <p className="mt-5 text-xl tabular-nums">
                  <span className="font-medium">{label.price}</span>
                  {label.duration ? (
                    <span className="ml-4 text-muted-foreground">
                      {label.duration}
                    </span>
                  ) : null}
                </p>
                {label.note ? (
                  <p className="mt-1 text-muted-foreground">{label.note}</p>
                ) : null}
                {service.description ? (
                  <p className="mt-6 max-w-xl text-lg leading-relaxed whitespace-pre-line">
                    {service.description}
                  </p>
                ) : null}

                {service.isBookable ? (
                  <NextFreeHour serviceId={service.id} />
                ) : null}

                {/* La barre fixe du bas s'efface quand un vrai bouton de
                    réservation est à l'écran. */}
                <div
                  data-primary-booking-cta
                  className="mt-8 flex flex-wrap items-center gap-x-6 gap-y-2"
                >
                  {service.isBookable ? (
                    <>
                      <Button asChild size="lg">
                        <Link
                          href={buildServiceReservationPath(service.slug)}
                          data-attr="reserver-soin"
                        >
                          Réserver ce soin
                        </Link>
                      </Button>
                      <a
                        href={`tel:${contact.phoneRaw}`}
                        data-attr="appeler-soin"
                        className="inline-flex min-h-11 items-center font-medium underline decoration-foreground/30 underline-offset-6 hover:decoration-foreground"
                      >
                        {contact.phone}
                      </a>
                    </>
                  ) : (
                    <Button asChild size="lg">
                      <a
                        href={`tel:${contact.phoneRaw}`}
                        data-attr="appeler-soin"
                      >
                        Appeler le {contact.phone}
                      </a>
                    </Button>
                  )}
                </div>
                {service.isBookable ? null : (
                  <p className="mt-3 text-muted-foreground">
                    Ce soin se réserve par téléphone, car sa durée dépend de la
                    zone à traiter.
                  </p>
                )}
              </div>

              {service.imageUrl ? (
                <Image
                  src={service.imageUrl}
                  alt={`${label.name}, ${category.name}`}
                  width={880}
                  height={880}
                  sizes="(min-width: 1024px) 34rem, 100vw"
                  priority
                  className={`w-full rounded-xl ${
                    service.imageDisplayMode === 'CONTAIN'
                      ? 'aspect-video bg-muted object-contain'
                      : 'aspect-4/3 object-cover lg:aspect-square'
                  }`}
                />
              ) : (
                <div className="hidden justify-center rounded-xl bg-brand-subtle lg:flex">
                  <img
                    src={getCategoryIllustration(category.id)}
                    alt=""
                    width={320}
                    height={320}
                    className="my-20 size-64"
                  />
                </div>
              )}
            </div>
          </div>
        </section>

        {service.consentFormUrl ? (
          <section className="bg-brand-subtle px-5 py-14 sm:px-8 md:py-20 lg:px-6">
            <div className="mx-auto max-w-6xl">
              <h2 className="font-heading text-title">Avant de venir</h2>
              <div className="mt-8 rounded-xl bg-card p-5 sm:flex sm:items-center sm:justify-between sm:gap-8 sm:p-6">
                <div>
                  <h3 className="text-lg font-medium">
                    Un formulaire à apporter
                  </h3>
                  <p className="mt-1 leading-relaxed text-muted-foreground">
                    Imprimez-le, remplissez-le et prenez-le avec vous. Sans lui,
                    le soin ne peut pas commencer.
                  </p>
                </div>
                <Button
                  asChild
                  variant="outline"
                  className="mt-4 shrink-0 sm:mt-0"
                >
                  <a
                    href={service.consentFormUrl}
                    target="_blank"
                    rel="noopener noreferrer"
                  >
                    Télécharger (PDF)
                  </a>
                </Button>
              </div>
            </div>
          </section>
        ) : null}

        {siblings.length > 0 ? (
          <section className="px-5 py-14 sm:px-8 md:py-20 lg:px-6">
            <div className="mx-auto max-w-6xl lg:grid lg:grid-cols-[20rem_1fr] lg:gap-16">
              <h2 className="font-heading text-title">
                {category.name}, les autres soins
              </h2>
              <ul className="mt-6 divide-y border-y lg:mt-0">
                {siblings.map(sibling => {
                  const other = describeService(sibling, category.name)
                  return (
                    <li key={sibling.id}>
                      <Link
                        href={`/prestations/${sibling.slug}`}
                        viewTransition
                        className="group flex min-h-14 items-center justify-between gap-4 py-3"
                      >
                        <span className="font-medium decoration-primary/50 underline-offset-4 group-hover:underline">
                          {other.name}
                        </span>
                        <span className="shrink-0 tabular-nums">
                          {other.price}
                          <span className="ml-3 inline-block min-w-16 text-right text-muted-foreground">
                            {other.duration}
                          </span>
                        </span>
                      </Link>
                    </li>
                  )
                })}
              </ul>
            </div>
          </section>
        ) : null}
      </article>
    </PublicShell>
  )
}

const ServiceOrFamilyPage = () => {
  const found = useLoaderData<typeof loader>()
  return 'family' in found ? (
    <FamilyPage {...found} />
  ) : (
    <ServiceDetails {...found} />
  )
}

export default ServiceOrFamilyPage
