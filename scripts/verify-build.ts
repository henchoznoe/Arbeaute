import { readdir, readFile, stat } from 'node:fs/promises'
import path from 'node:path'

/**
 * Remplace `scripts/verify-build-quality.ts` de la version Next.js : le build
 * échoue si une page publique n'est plus prérendue, si une page charge plus de
 * JavaScript que son budget, ou si une image publique est trop lourde.
 *
 * Le JavaScript d'une page est mesuré sur son HTML prérendu : les modules
 * qu'il précharge et ceux qu'il exécute, tels que le navigateur les télécharge.
 */
const client = 'build/client'

const prerendered = [
  '/',
  '/prestations',
  '/prestations/epilation-laser',
  '/forfaits',
  '/institut',
  '/contact',
  '/reservation',
  '/mentions-legales',
  '/conditions-generales',
  '/politique-de-confidentialite',
  '/offline',
] as const

/**
 * Octets non compressés, **moteur React et routeur compris** — environ
 * 390 Kio à eux seuls. Les budgets de la version Next.js ne comptaient que les
 * modules propres à la page ; mesuré comme ici, son accueil en chargeait
 * 652 Kio en décembre 2026, contre 440 Kio pour celui-ci. Les marges restent
 * serrées : un ajout notable doit faire échouer le build.
 */
const javascriptBudgets: Record<string, number> = {
  '/': 460 * 1024,
  '/prestations': 460 * 1024,
  '/reservation': 720 * 1024,
}

const imageExtensions = new Set([
  '.avif',
  '.gif',
  '.jpeg',
  '.jpg',
  '.png',
  '.webp',
])
const maximumImageBytes = 256 * 1024
const maximumPublicImagesBytes = 450 * 1024
/**
 * L'image de partage n'est jamais chargée par une page : seuls les réseaux
 * sociaux la lisent. La version Next.js la générait hors de `public/`.
 */
const outsidePageWeight = new Set(['og.jpg'])

const kib = (bytes: number): string => `${Math.ceil(bytes / 1024)} Kio`
const htmlFor = (route: string): string =>
  path.join(client, route === '/' ? '' : route.slice(1), 'index.html')

const listFiles = async (directory: string): Promise<string[]> => {
  const entries = await readdir(directory, { withFileTypes: true })
  const nested = await Promise.all(
    entries.map(entry => {
      const target = path.join(directory, entry.name)
      return entry.isDirectory() ? listFiles(target) : Promise.resolve([target])
    }),
  )
  return nested.flat()
}

const failures: string[] = []

for (const route of prerendered) {
  const html = await readFile(htmlFor(route), 'utf8').catch(() => null)
  if (html === null) failures.push(`${route} n’est plus prérendue.`)
}
console.info(`✓ ${prerendered.length} pages publiques vérifiées`)

for (const [route, budget] of Object.entries(javascriptBudgets)) {
  const html = await readFile(htmlFor(route), 'utf8')
  const modules = new Set(
    [...html.matchAll(/(?:href|src)="(\/assets\/[^"]+\.js)"/g)].map(
      match => match[1],
    ),
  )
  let bytes = 0
  for (const module of modules)
    bytes += (await stat(path.join(client, module))).size
  if (bytes > budget)
    failures.push(
      `${route} charge ${kib(bytes)} de JavaScript pour un budget de ${kib(budget)}.`,
    )
  else console.info(`✓ JavaScript ${route} : ${kib(bytes)} / ${kib(budget)}`)
}

const images = (await listFiles('public')).filter(
  file =>
    imageExtensions.has(path.extname(file).toLowerCase()) &&
    !outsidePageWeight.has(path.relative('public', file)),
)
let total = 0
for (const image of images) {
  const { size } = await stat(image)
  total += size
  if (size > maximumImageBytes)
    failures.push(
      `${image} pèse ${kib(size)} (maximum ${kib(maximumImageBytes)}).`,
    )
}
if (total > maximumPublicImagesBytes)
  failures.push(
    `Les images publiques pèsent ${kib(total)} pour un budget de ${kib(maximumPublicImagesBytes)}.`,
  )
else
  console.info(
    `✓ Images publiques : ${kib(total)} / ${kib(maximumPublicImagesBytes)}`,
  )

if (failures.length > 0) {
  for (const failure of failures) console.error(`✗ ${failure}`)
  process.exit(1)
}
