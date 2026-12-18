import { siteConfig } from '@/content/site'

/**
 * Adresse canonique d'une page : toujours l'hôte de production, sans slash
 * final, pour que le prérendu et l'`.htaccess` désignent la même URL.
 */
export const canonicalUrl = (path: `/${string}`): string =>
  path === '/' ? siteConfig.url : `${siteConfig.url}${path.replace(/\/+$/, '')}`

interface PageMetaOptions {
  readonly title: string
  readonly description: string
  readonly path: `/${string}`
  /** `false` pour l'espace client, l'administration et les erreurs. */
  readonly index?: boolean
}

export const pageMeta = ({
  title,
  description,
  path,
  index = true,
}: PageMetaOptions) => [
  { title },
  { name: 'description', content: description },
  { name: 'robots', content: index ? 'index, follow' : 'noindex, nofollow' },
  { tagName: 'link', rel: 'canonical', href: canonicalUrl(path) },
  { property: 'og:type', content: 'website' },
  { property: 'og:locale', content: siteConfig.locale },
  { property: 'og:site_name', content: siteConfig.name },
  { property: 'og:title', content: title },
  { property: 'og:description', content: description },
  { property: 'og:url', content: canonicalUrl(path) },
]
