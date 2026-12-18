import type { MetaDescriptor } from 'react-router'
import type { OpeningDay } from '@/lib/catalog/types'
import { siteConfig } from '@/lib/config/site'
import { contact } from '@/lib/constants/contact'
import { formatPrice } from '@/lib/utils/format'

interface PageMetadataImage {
  readonly url: string
  readonly alt: string
}

interface PageMetadataOptions {
  /** Titre de la page ; « | Arbeauté » est ajouté, comme le gabarit de Next. */
  readonly title: string
  readonly description: string
  readonly path: `/${string}` | '/'
  /** Passe à false pour les pages privées (espace client, etc.). */
  readonly index?: boolean
  readonly image?: PageMetadataImage
  /** Titre complet, sans gabarit : l'accueil porte déjà le nom de l'institut. */
  readonly absoluteTitle?: boolean
}

const DEFAULT_SOCIAL_IMAGE: PageMetadataImage = {
  url: siteConfig.ogImage,
  alt: 'Arbeauté — Soins esthétiques à Bulle',
}

/**
 * Adresse canonique d'une page : toujours `https://www.arbeaute-bulle.ch`,
 * sans slash final, pour que le prérendu et l'`.htaccess` désignent la même URL.
 */
const canonicalUrl = (path: `/${string}` | '/'): string =>
  path === '/' ? siteConfig.url : `${siteConfig.url}${path.replace(/\/+$/, '')}`

const absolute = (url: string): string =>
  url.startsWith('http') ? url : `${siteConfig.url}${url}`

/** Port de `createPageMetadata` : les mêmes balises, au format `meta` de React Router. */
export const createPageMetadata = ({
  title,
  description,
  path,
  index = true,
  image = DEFAULT_SOCIAL_IMAGE,
  absoluteTitle = false,
}: Readonly<PageMetadataOptions>): MetaDescriptor[] => {
  const fullTitle = absoluteTitle ? title : `${title} | ${siteConfig.name}`
  const url = canonicalUrl(path)
  const imageUrl = absolute(image.url)
  return [
    { title: fullTitle },
    { name: 'description', content: description },
    {
      name: 'robots',
      content: index ? 'index, follow' : 'noindex, nofollow',
    },
    { tagName: 'link', rel: 'canonical', href: url },
    { property: 'og:type', content: 'website' },
    { property: 'og:locale', content: siteConfig.locale },
    { property: 'og:site_name', content: siteConfig.name },
    // Comme Next.js : le gabarit « | Arbeauté » ne s'applique qu'à <title>.
    { property: 'og:title', content: title },
    { property: 'og:description', content: description },
    { property: 'og:url', content: url },
    { property: 'og:image', content: imageUrl },
    { property: 'og:image:alt', content: image.alt },
    { name: 'twitter:card', content: 'summary_large_image' },
    { name: 'twitter:title', content: title },
    { name: 'twitter:description', content: description },
    { name: 'twitter:image', content: imageUrl },
  ]
}

export const createCatalogPriceRange = (
  pricesInCents: readonly number[],
): string | undefined => {
  if (pricesInCents.length === 0) return undefined

  const minimum = Math.min(...pricesInCents)
  const maximum = Math.max(...pricesInCents)
  return minimum === maximum
    ? formatPrice(minimum)
    : `${formatPrice(minimum)}–${formatPrice(maximum)}`
}

export const createWebsiteJsonLd = () => ({
  '@context': 'https://schema.org',
  '@type': 'WebSite',
  '@id': `${siteConfig.url}/#website`,
  url: siteConfig.url,
  name: siteConfig.name,
  alternateName: 'Arbeauté Bulle',
  inLanguage: siteConfig.language,
})

const SCHEMA_DAY_BY_LABEL: Record<string, string> = {
  Lundi: 'Monday',
  Mardi: 'Tuesday',
  Mercredi: 'Wednesday',
  Jeudi: 'Thursday',
  Vendredi: 'Friday',
  Samedi: 'Saturday',
  Dimanche: 'Sunday',
}

/**
 * Fiche BeautySalon (sous-type de LocalBusiness) pour le pack Local SEO de
 * Google : adresse, géolocalisation et horaires réels tirés des
 * disponibilités hebdomadaires gérées par Arzu dans l'administration.
 */
export const createLocalBusinessJsonLd = (
  openingHours: readonly OpeningDay[],
  priceRange?: string,
) => ({
  '@context': 'https://schema.org',
  '@type': 'BeautySalon',
  '@id': `${siteConfig.url}/#institut`,
  name: contact.name,
  image: `${siteConfig.url}/arzu.jpeg`,
  url: siteConfig.url,
  telephone: contact.phoneRaw,
  email: contact.email,
  ...(priceRange ? { priceRange } : {}),
  address: {
    '@type': 'PostalAddress',
    streetAddress: 'Place du marché 25',
    postalCode: '1630',
    addressLocality: 'Bulle',
    addressRegion: 'FR',
    addressCountry: 'CH',
  },
  geo: {
    '@type': 'GeoCoordinates',
    latitude: siteConfig.geo.latitude,
    longitude: siteConfig.geo.longitude,
  },
  hasMap: contact.mapsUrl,
  sameAs: [contact.social.facebook, contact.social.instagram],
  openingHoursSpecification: openingHours.flatMap(day =>
    day.ranges.map(range => ({
      '@type': 'OpeningHoursSpecification',
      dayOfWeek: `https://schema.org/${SCHEMA_DAY_BY_LABEL[day.day]}`,
      opens: range.start,
      closes: range.end,
    })),
  ),
})
