import type { CatalogCategory } from '@/lib/catalog/types'
import { contact } from '@/lib/constants/contact'
import { formatServiceLabel } from '@/lib/reservation/service-label'
import { formatPrice } from '@/lib/utils/format'

/**
 * Une prestation retrouvée par son adresse, avec son groupe.
 *
 * Cherchée dans le catalogue figé au build : chaque page soin est prérendue,
 * aucune requête n'a lieu à la visite.
 */

type CatalogService = CatalogCategory['services'][number]

export interface ServicePageData {
  service: CatalogService
  category: Pick<CatalogCategory, 'id' | 'name' | 'color'>
  /** Les autres soins du même groupe, pour proposer une suite. */
  siblings: CatalogService[]
}

interface ServiceMetaDescriptionOptions {
  readonly serviceName: string
  readonly categoryName: string
  readonly description: string | null
  readonly durationMinutes: number
  readonly priceCents: number
  readonly priceNote: string | null
}

const META_DESCRIPTION_MAX_LENGTH = 160

const truncateMetaDescription = (description: string): string => {
  if (description.length <= META_DESCRIPTION_MAX_LENGTH) return description

  const shortened = description.slice(0, META_DESCRIPTION_MAX_LENGTH - 1)
  const lastSpace = shortened.lastIndexOf(' ')
  return `${shortened.slice(0, lastSpace)}…`
}

/** Description propre à chaque soin, concise et utile dans un résultat Google. */
export const buildServiceMetaDescription = ({
  serviceName,
  categoryName,
  description,
  durationMinutes,
  priceCents,
  priceNote,
}: Readonly<ServiceMetaDescriptionOptions>): string => {
  const label = formatServiceLabel(serviceName, categoryName)
  const price = `${formatPrice(priceCents)}${priceNote === '/ min' ? ' / min' : ''}`
  const details =
    description?.trim() ||
    'Découvrez le soin, ses informations utiles et les modalités de rendez-vous.'

  return truncateMetaDescription(
    `${label} chez ${contact.name} à Bulle : ${durationMinutes} min, ${price}. ${details}`,
  )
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
        color: category.color,
      },
      siblings: category.services.filter(item => item.id !== service.id),
    }
  }

  return null
}
