import { readFile } from 'node:fs/promises'
import type { PublicCatalog } from '@/lib/catalog/types'

/**
 * Le catalogue figé dans le build, lu par les `loader` des pages prérendues.
 * `scripts/catalog.ts` l'écrit avant chaque build depuis l'API de production
 * (ou, à défaut, depuis l'instantané versionné) : le module `.server` ne part
 * jamais dans le navigateur, seules les données de chaque page y vont.
 */
let cached: Promise<PublicCatalog> | null = null

export const loadCatalog = (): Promise<PublicCatalog> => {
  // Chemin relatif au projet : le module est regroupé dans build/server au
  // prérendu, son propre emplacement ne dit plus rien du fichier.
  cached ??= readFile('src/content/catalog.json', 'utf8').then(
    text => JSON.parse(text) as PublicCatalog,
  )
  return cached
}
