import { ChevronLeft } from 'lucide-react'
import {
  data,
  type LoaderFunctionArgs,
  type MetaArgs,
  useLoaderData,
} from 'react-router'
import { PublicShell } from '@/components/layout/public-shell'
import { Button } from '@/components/ui/button'
import { Image } from '@/components/ui/image'
import { Link } from '@/components/ui/link'
import { loadCatalog } from '@/lib/catalog/catalog.server'
import { getCategoryIllustration } from '@/lib/catalog/illustration'
import { getServiceCareContent } from '@/lib/catalog/service-content'
import {
  buildServiceMetaDescription,
  findServiceBySlug,
} from '@/lib/catalog/service-page'
import { createPageMetadata } from '@/lib/config/seo'
import { contact } from '@/lib/constants/contact'
import { buildServiceReservationPath } from '@/lib/reservation/deep-link'
import {
  describeService,
  formatServiceLabel,
} from '@/lib/reservation/service-label'

/**
 * Une page par soin.
 *
 * Le catalogue portait déjà tout ce contenu — comment se préparer,
 * contre-indications, résultats attendus, suites du soin, trois
 * questions-réponses, note de prix — replié dans un dépliant « à savoir avant
 * de réserver », au milieu d'une page d'accueil de onze mille pixels. Personne
 * ne l'ouvrait, et rien de tout cela n'était indexable.
 *
 * Chaque adresse est prérendue depuis le catalogue figé au build
 * (react-router.config.ts) ; une prestation ajoutée dans l'administration
 * déclenche une nouvelle publication, qui crée sa page.
 */
export const loader = async ({ params }: LoaderFunctionArgs) => {
  const found = findServiceBySlug(
    (await loadCatalog()).categories,
    params.slug ?? '',
  )
  if (!found) throw data(null, { status: 404 })
  return found
}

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

  const { service, category } = found
  const serviceLabel = formatServiceLabel(service.name, category.name)
  return createPageMetadata({
    title: serviceLabel,
    description: buildServiceMetaDescription({
      serviceName: service.name,
      categoryName: category.name,
      description: service.description,
      durationMinutes: service.durationMinutes,
      priceCents: service.priceCents,
      priceNote: service.priceNote,
    }),
    path: `/prestations/${slug}`,
    image: service.imageUrl
      ? {
          url: service.imageUrl,
          alt: `${serviceLabel} chez ${contact.name}`,
        }
      : undefined,
  })
}

const ServiceDetailPage = () => {
  const { service, category, siblings } = useLoaderData<typeof loader>()
  const { details, faq } = getServiceCareContent(service)
  const label = describeService(service, category.name)

  return (
    <PublicShell>
      <article>
        <section className="px-5 pt-22 pb-14 sm:px-8 md:pt-28 md:pb-20 lg:px-6">
          <div className="mx-auto max-w-6xl">
            <Link
              href={`/prestations#${category.id}`}
              viewTransition
              className="-ml-1 inline-flex min-h-11 items-center gap-1 text-muted-foreground underline-offset-4 hover:text-foreground hover:underline"
            >
              <ChevronLeft className="size-4" aria-hidden="true" />
              Toutes les prestations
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
                  <p className="mt-6 max-w-xl text-lg leading-relaxed">
                    {service.description}
                  </p>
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
                        <Link href={buildServiceReservationPath(service.slug)}>
                          Réserver ce soin
                        </Link>
                      </Button>
                      <a
                        href={`tel:${contact.phoneRaw}`}
                        className="inline-flex min-h-11 items-center font-medium underline decoration-foreground/30 underline-offset-6 hover:decoration-foreground"
                      >
                        {contact.phone}
                      </a>
                    </>
                  ) : (
                    <Button asChild size="lg">
                      <a href={`tel:${contact.phoneRaw}`}>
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

        {details.length > 0 || service.consentFormUrl ? (
          <section className="bg-brand-subtle px-5 py-14 sm:px-8 md:py-20 lg:px-6">
            <div className="mx-auto max-w-6xl">
              <h2 className="font-heading text-title">Avant de venir</h2>
              {service.consentFormUrl ? (
                <div className="mt-8 rounded-xl bg-card p-5 sm:flex sm:items-center sm:justify-between sm:gap-8 sm:p-6">
                  <div>
                    <h3 className="text-lg font-medium">
                      Un formulaire à apporter
                    </h3>
                    <p className="mt-1 leading-relaxed text-muted-foreground">
                      Imprimez-le, remplissez-le et prenez-le avec vous. Sans
                      lui, le soin ne peut pas commencer.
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
              ) : null}
              <div className="mt-8 grid gap-x-16 gap-y-10 md:grid-cols-2">
                {details.map(detail => (
                  <div key={detail.label}>
                    <h3 className="text-lg font-medium">{detail.label}</h3>
                    <p className="mt-2 leading-relaxed whitespace-pre-line text-muted-foreground">
                      {detail.value}
                    </p>
                  </div>
                ))}
              </div>
            </div>
          </section>
        ) : null}

        {faq.length > 0 ? (
          <section className="px-5 pt-14 sm:px-8 md:pt-20 lg:px-6">
            <div className="mx-auto max-w-6xl lg:grid lg:grid-cols-[20rem_1fr] lg:gap-16">
              <h2 className="font-heading text-title">Questions fréquentes</h2>
              <dl className="mt-6 divide-y border-y lg:mt-0">
                {faq.map(item => (
                  <div key={item.question} className="py-5">
                    <dt className="text-lg font-medium">{item.question}</dt>
                    <dd className="mt-1 leading-relaxed whitespace-pre-line text-muted-foreground">
                      {item.answer}
                    </dd>
                  </div>
                ))}
              </dl>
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

export default ServiceDetailPage
