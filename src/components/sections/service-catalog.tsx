import { useDeferredValue, useState } from 'react'
import {
  CatalogEmptyState,
  CatalogSearch,
} from '@/components/catalog/catalog-filters'
import { Image } from '@/components/ui/image'
import { Link } from '@/components/ui/link'
import { familyPath, hasFamilyPage } from '@/lib/catalog/family'
import { filterCatalog } from '@/lib/catalog/filter'
import { getCategoryIllustration } from '@/lib/catalog/illustration'
import type { CatalogCategory } from '@/lib/catalog/types'
import { contact } from '@/lib/constants/contact'
import { buildServiceReservationPath } from '@/lib/reservation/deep-link'
import { describeService } from '@/lib/reservation/service-label'

const bookingLinkClass =
  'relative z-10 inline-flex min-h-11 items-center font-medium text-primary underline decoration-primary/35 underline-offset-5 hover:decoration-primary'

type CatalogService = CatalogCategory['services'][number]

/** Une affiche avec du texte (`CONTAIN`) ne fait pas une grande photo. */
const hasPhoto = (service: CatalogService): boolean =>
  service.imageUrl !== null && service.imageDisplayMode !== 'CONTAIN'

const CategoryChapter = ({
  category,
  familiesWithPage,
}: Readonly<{
  category: CatalogCategory
  familiesWithPage: ReadonlySet<string>
}>) => {
  // La recherche filtre les soins : la page, elle, existe toujours.
  const hasPage = familiesWithPage.has(category.id)
  const [hoveredId, setHoveredId] = useState<string | null>(null)
  const photo =
    category.services.find(
      service => service.id === hoveredId && hasPhoto(service),
    ) ?? category.services.find(hasPhoto)

  return (
    <section
      id={category.id}
      aria-labelledby={`${category.id}-title`}
      className="scroll-mt-32 pt-14 md:pt-20 lg:grid lg:grid-cols-[20rem_1fr] lg:gap-16"
    >
      <div className="lg:sticky lg:top-36 lg:self-start">
        <div className="flex items-center gap-4 lg:block">
          <img
            src={getCategoryIllustration(category.id)}
            alt=""
            width={160}
            height={160}
            loading="lazy"
            className="size-16 shrink-0 lg:size-20"
          />
          <h2
            id={`${category.id}-title`}
            className="font-heading text-title lg:mt-3"
          >
            {hasPage ? (
              <Link
                href={familyPath(category)}
                viewTransition
                className="decoration-primary/50 underline-offset-6 hover:underline"
              >
                {category.name}
              </Link>
            ) : (
              category.name
            )}
          </h2>
        </div>
        {category.description ? (
          <p className="mt-2 leading-relaxed text-muted-foreground">
            {category.description}
          </p>
        ) : null}
        {hasPage ? (
          <Link
            href={familyPath(category)}
            viewTransition
            className={`${bookingLinkClass} mt-1`}
          >
            Séances, préparation, questions
          </Link>
        ) : null}
        {photo?.imageUrl ? (
          <Image
            key={photo.id}
            src={photo.imageUrl}
            alt=""
            width={640}
            height={640}
            sizes="20rem"
            className="mt-6 hidden aspect-square w-full animate-in rounded-xl object-cover duration-300 fade-in lg:block"
          />
        ) : null}
      </div>

      <ul className="mt-5 divide-y border-y lg:mt-0">
        {category.services.map(service => {
          const label = describeService(service, category.name)
          return (
            // La ligne entière mène au soin ; le lien s'étend par un
            // pseudo-élément pour que « Réserver » reste une cible distincte.
            <li
              key={service.id}
              onPointerEnter={() => setHoveredId(service.id)}
              className="group relative flex gap-4 py-5"
            >
              {service.imageUrl ? (
                <Image
                  src={service.imageUrl}
                  alt=""
                  width={72}
                  height={72}
                  sizes="4.5rem"
                  className={`size-18 shrink-0 rounded-lg lg:hidden ${service.imageDisplayMode === 'CONTAIN' ? 'bg-muted object-contain' : 'object-cover'}`}
                />
              ) : null}
              <div className="min-w-0 flex-1 lg:flex lg:items-start lg:gap-8">
                <div className="min-w-0 lg:flex-1">
                  <h3 className="text-lg leading-snug font-medium">
                    <Link
                      href={`/prestations/${service.slug}`}
                      viewTransition
                      className="decoration-primary/50 underline-offset-4 after:absolute after:inset-0 after:content-[''] group-hover:underline"
                    >
                      {label.name}
                    </Link>
                  </h3>
                  {service.description ? (
                    <p className="mt-1 line-clamp-2 leading-relaxed text-muted-foreground">
                      {service.description}
                    </p>
                  ) : null}
                </div>
                <div className="mt-2 flex flex-wrap items-center justify-between gap-x-4 lg:mt-0 lg:w-68 lg:flex-nowrap lg:items-start">
                  <p className="tabular-nums">
                    <span className="font-medium">{label.price}</span>
                    {label.duration ? (
                      <span className="ml-3 text-muted-foreground">
                        {label.duration}
                      </span>
                    ) : null}
                    {label.note ? (
                      <span className="block text-sm text-muted-foreground">
                        {label.note}
                      </span>
                    ) : null}
                  </p>
                  {service.isBookable ? (
                    <Link
                      href={buildServiceReservationPath(service.slug)}
                      data-attr="reserver-liste"
                      aria-label={`Réserver ${label.name}, ${category.name}`}
                      className={`${bookingLinkClass} lg:-mt-2.5`}
                    >
                      Réserver
                    </Link>
                  ) : (
                    <a
                      href={`tel:${contact.phoneRaw}`}
                      data-attr="appeler-liste"
                      className={`${bookingLinkClass} lg:-mt-2.5`}
                    >
                      Appeler
                    </a>
                  )}
                </div>
              </div>
            </li>
          )
        })}
      </ul>
    </section>
  )
}

export const ServiceCatalog = ({
  categories,
}: Readonly<{ categories: CatalogCategory[] }>) => {
  const [query, setQuery] = useState('')
  const familiesWithPage = new Set(
    categories.filter(hasFamilyPage).map(category => category.id),
  )
  const visible = filterCatalog(categories, useDeferredValue(query), null)

  return (
    <>
      <CatalogSearch
        id="service-search"
        query={query}
        onQueryChange={setQuery}
      />
      <p className="sr-only" aria-live="polite">
        {query
          ? `${visible.reduce((count, category) => count + category.services.length, 0)} soins trouvés`
          : ''}
      </p>

      <nav
        aria-label="Familles de soins"
        className="sticky top-16 z-30 -mx-5 mt-6 border-b bg-background px-5 sm:-mx-8 sm:px-8 lg:mx-0 lg:px-0"
      >
        <ul className="flex gap-x-5 overflow-x-auto [scrollbar-width:none] lg:flex-wrap [&::-webkit-scrollbar]:hidden">
          {visible.map(category => (
            <li key={category.id} className="shrink-0">
              <a
                href={`#${category.id}`}
                className="inline-flex min-h-12 items-center font-medium text-muted-foreground transition-colors hover:text-primary lg:text-sm"
              >
                {category.name}
              </a>
            </li>
          ))}
        </ul>
      </nav>

      {visible.length > 0 ? (
        visible.map(category => (
          <CategoryChapter
            key={category.id}
            category={category}
            familiesWithPage={familiesWithPage}
          />
        ))
      ) : (
        <CatalogEmptyState page="prestations" onReset={() => setQuery('')} />
      )}
    </>
  )
}
