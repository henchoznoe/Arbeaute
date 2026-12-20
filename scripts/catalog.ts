import { copyFile, writeFile } from 'node:fs/promises'

/**
 * Fige le catalogue que le build prérend dans `src/content/catalog.json`.
 *
 * - `CATALOG_URL` défini (CI de production) : lu depuis l'API en ligne, et un
 *   échec arrête le build — publier un catalogue périmé sans le savoir serait
 *   pire que ne rien publier.
 * - Sinon (poste de développement, pull request) : l'instantané versionné
 *   `src/content/catalog.snapshot.json`, issu du catalogue de développement.
 */
const target = 'src/content/catalog.json'
const source = process.env.CATALOG_URL

if (!source) {
  await copyFile('src/content/catalog.snapshot.json', target)
  console.log('Catalogue : instantané versionné.')
} else {
  const response = await fetch(source, {
    headers: { Accept: 'application/json' },
    signal: AbortSignal.timeout(20_000),
  })
  if (!response.ok)
    throw new Error(`Catalogue indisponible (${response.status}) : ${source}`)
  const catalog = (await response.json()) as { categories?: unknown[] }
  if (!Array.isArray(catalog.categories))
    throw new Error('Réponse du catalogue inattendue.')
  await writeFile(target, `${JSON.stringify(catalog, null, 2)}\n`)
  console.log(
    `Catalogue : ${catalog.categories.length} groupes lus depuis ${source}.`,
  )
}
