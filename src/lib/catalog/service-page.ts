import type { CatalogCategory } from '@/lib/catalog/types'
import { siteConfig } from '@/lib/config/site'
import { contact } from '@/lib/constants/contact'
import { describeService, PER_MINUTE } from '@/lib/reservation/service-label'

/**
 * Une prestation retrouvée par son adresse, avec son groupe.
 *
 * Cherchée dans le catalogue figé au build : chaque page soin est prérendue,
 * aucune requête n'a lieu à la visite.
 */

type CatalogService = CatalogCategory['services'][number]

export interface ServicePageData {
  service: CatalogService
  category: Pick<CatalogCategory, 'id' | 'name' | 'description' | 'color'>
  /** Les autres soins du même groupe, pour proposer une suite. */
  siblings: CatalogService[]
}

type ServiceForSearch = Pick<
  CatalogService,
  | 'slug'
  | 'name'
  | 'description'
  | 'durationMinutes'
  | 'priceCents'
  | 'priceNote'
  | 'imageUrl'
  | 'isBookable'
>
type CategoryForSearch = Pick<CatalogCategory, 'name' | 'description'>

/**
 * Le nom du soin comme on le cherche : « Épilation laser visage ». Un groupe
 * qui range des soins différents (« Soins visage », « Sourcils & Cils ») n'y
 * ajoute rien : « Microblading » se suffit.
 */
const searchName = (
  service: Pick<ServiceForSearch, 'name' | 'priceNote'>,
  category: Pick<CategoryForSearch, 'name'>,
): string => {
  if (service.priceNote === PER_MINUTE) return category.name
  if (/^Soins\b|&/.test(category.name)) return service.name
  // « Visage » perd sa majuscule, un sigle la garde.
  const name = service.name.replace(/^\p{Lu}(?=\p{Ll})/u, letter =>
    letter.toLowerCase(),
  )
  return `${category.name} ${name}`
}

/** « Épilation laser visage à Bulle » ; « | Arbeauté » s'ajoute ensuite. */
export const buildServiceTitle = (
  service: ServiceForSearch,
  category: CategoryForSearch,
): string => `${searchName(service, category)} à Bulle`

const META_DESCRIPTION_MAX_LENGTH = 160

const truncateMetaDescription = (description: string): string => {
  if (description.length <= META_DESCRIPTION_MAX_LENGTH) return description

  const shortened = description.slice(0, META_DESCRIPTION_MAX_LENGTH - 1)
  const lastSpace = shortened.lastIndexOf(' ')
  return `${shortened.slice(0, lastSpace)}…`
}

/**
 * Description propre à chaque soin, concise et utile dans un résultat Google.
 * Un soin sans texte prend celui de son groupe, jamais une phrase vide.
 */
export const buildServiceMetaDescription = (
  service: ServiceForSearch,
  category: CategoryForSearch,
): string => {
  const { duration, price } = describeService(service, category.name)
  const facts = [duration, price].filter(Boolean).join(', ')
  // Les retours à la ligne de la description ne valent que sur la page.
  const ownText = service.description?.trim()
  const details = (ownText || category.description || '')
    .replace(/\s+/g, ' ')
    .trim()
  // Le texte d'un soin le nomme déjà, comme le titre au-dessus : ne pas le
  // répéter laisse la place à ce qui donne envie.
  const opening = ownText
    ? `À Bulle, ${facts}.`
    : `${buildServiceTitle(service, category)}, chez ${contact.name} : ${facts}.`
  const description = [opening, details].filter(Boolean).join(' ')
  const invitation = service.isBookable
    ? ' Réservation en ligne.'
    : ' Sur rendez-vous, par téléphone.'

  return description.length + invitation.length <= META_DESCRIPTION_MAX_LENGTH
    ? description + invitation
    : truncateMetaDescription(description)
}

/**
 * Le soin, son prix et son fil d'Ariane pour les moteurs. Pas d'avis : Google
 * n'affiche pas les étoiles qu'un commerce se donne à lui-même.
 */
export const createServiceJsonLd = (
  service: ServiceForSearch,
  category: CategoryForSearch,
) => {
  const url = `${siteConfig.url}/prestations/${service.slug}`
  const name = searchName(service, category)
  const price = (service.priceCents / 100).toFixed(2)
  const description = service.description?.trim() || category.description

  return [
    {
      '@context': 'https://schema.org',
      '@type': 'Service',
      '@id': `${url}#soin`,
      name,
      serviceType: category.name,
      url,
      ...(description ? { description } : {}),
      ...(service.imageUrl
        ? { image: new URL(service.imageUrl, siteConfig.url).href }
        : {}),
      // La fiche complète de l'institut est sur chaque page (voir root.tsx).
      provider: { '@id': `${siteConfig.url}/#institut` },
      areaServed: { '@type': 'City', name: 'Bulle' },
      offers: {
        '@type': 'Offer',
        url,
        priceCurrency: 'CHF',
        price,
        ...(service.priceNote === PER_MINUTE
          ? {
              priceSpecification: {
                '@type': 'UnitPriceSpecification',
                price,
                priceCurrency: 'CHF',
                unitCode: 'MIN',
              },
            }
          : {}),
      },
    },
    {
      '@context': 'https://schema.org',
      '@type': 'BreadcrumbList',
      itemListElement: [
        { name: 'Accueil', item: siteConfig.url },
        { name: 'Prestations', item: `${siteConfig.url}/prestations` },
        { name, item: url },
      ].map((entry, index) => ({
        '@type': 'ListItem',
        position: index + 1,
        ...entry,
      })),
    },
  ]
}

export const findServiceBySlug = (
  categories: readonly CatalogCategory[],
  slug: string,
): ServicePageData | null => {
  for (const category of categories) {
    const service = category.services.find(item => item.slug === slug)
    if (!service) continue

    return {
      service,
      category: {
        id: category.id,
        name: category.name,
        description: category.description,
        color: category.color,
      },
      siblings: category.services.filter(item => item.id !== service.id),
    }
  }

  return null
}
