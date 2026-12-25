import { apiGet } from '@/lib/api/client'
import type { PublicCatalog } from '@/lib/catalog/types'

/** Le temps de passer d'une page à l'autre sans tout relire. */
const FRESH_MS = 30_000
/** Au-delà, la page garde ce que le build y a mis. */
const TIMEOUT_MS = 5_000

let last: { at: number; catalog: Promise<PublicCatalog | null> } | null = null

/**
 * Le catalogue du moment. Les pages publiques sont prérendues, puis le relisent
 * à l'arrivée : une modification d'Arzu s'y voit dès l'enregistrement, sans
 * attendre la reconstruction de la nuit. `null` si l'API ne répond pas.
 */
export const readLiveCatalog = (): Promise<PublicCatalog | null> => {
  if (last && Date.now() - last.at < FRESH_MS) return last.catalog
  const catalog = Promise.race([
    apiGet<PublicCatalog>('/api/public/catalog'),
    new Promise<null>(resolve => setTimeout(resolve, TIMEOUT_MS, null)),
  ])
  const entry = { at: Date.now(), catalog }
  last = entry
  void catalog.then(value => {
    // Un échec ne se garde pas : la page suivante réessaie.
    if (!value && last === entry) last = null
  })
  return catalog
}

/** Ce qu'une page affiche : le catalogue du moment, sinon celui du build. */
export const liveOr = async <T>(
  pick: (catalog: PublicCatalog) => T,
  built: () => Promise<T>,
): Promise<T> => {
  const catalog = await readLiveCatalog()
  return catalog ? pick(catalog) : built()
}
