import { existsSync, readFileSync } from 'node:fs'
import type { Config } from '@react-router/dev/config'

/**
 * Aucun rendu serveur : Hostinger ne fait tourner que PHP. Chaque page
 * publique est prérendue au build depuis le catalogue figé par
 * `scripts/catalog.ts` — une page par soin comprise.
 */
// Avant le premier build (lint, analyse du code mort), le catalogue n'est pas
// encore figé : l'instantané versionné en tient lieu.
const catalogFile = existsSync('src/content/catalog.json')
  ? 'src/content/catalog.json'
  : 'src/content/catalog.snapshot.json'
const catalog = JSON.parse(readFileSync(catalogFile, 'utf8')) as {
  categories: { services: { slug: string }[] }[]
}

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
    '/reservation',
    '/mentions-legales',
    '/conditions-generales',
    '/politique-de-confidentialite',
    '/offline',
    '/404',
  ],
} satisfies Config
