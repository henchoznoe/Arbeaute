import { readFileSync } from 'node:fs'
import type { Config } from '@react-router/dev/config'

/**
 * Aucun rendu serveur : Hostinger ne fait tourner que PHP. Chaque page
 * publique est prérendue au build depuis le catalogue figé par
 * `scripts/catalog.ts` — une page par soin comprise.
 */
const catalog = JSON.parse(
  readFileSync('src/content/catalog.json', 'utf8'),
) as { categories: { services: { slug: string }[] }[] }

const servicePaths = catalog.categories.flatMap(category =>
  category.services.map(service => `/prestations/${service.slug}`),
)

export default {
  appDirectory: 'src',
  ssr: false,
  prerender: [
    '/',
    '/prestations',
    ...servicePaths,
    '/forfaits',
    '/institut',
    '/contact',
    '/mentions-legales',
    '/conditions-generales',
    '/politique-de-confidentialite',
    '/offline',
    '/404',
  ],
} satisfies Config
