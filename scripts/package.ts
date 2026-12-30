import { createHash } from 'node:crypto'
import { existsSync } from 'node:fs'
import { cp, mkdir, readdir, readFile, rm, writeFile } from 'node:fs/promises'
import { join, relative } from 'node:path'

/**
 * Assemble `dist/hostinger`, copie exacte de ce que reçoit `public_html` :
 * les pages du build, puis l'API sans ses tests ni ses outils de
 * développement. Les sommes SHA-256 sont vérifiées sur le serveur avant
 * publication, et le manifeste permet de ne retirer que nos propres fichiers.
 */

const maps = (await readdir('build/client', { recursive: true })).filter(file =>
  file.endsWith('.map'),
)
if (maps.length > 0)
  throw new Error(
    `${maps.length} cartes de code dans build/client : elles ne se publient pas.`,
  )

// Le site de production doit rester indexable, la recette jamais : le
// robots.txt doit correspondre à l'adresse visée par ce déploiement.
const production = process.env.SITE_ORIGIN === 'https://www.arbeaute-bulle.ch'
const robots = await readFile('build/client/robots.txt', 'utf8')
if (production === /^Disallow: \/\s*$/m.test(robots))
  throw new Error(
    'robots.txt ne correspond pas à la cible : reconstruire avec SITE_ORIGIN.',
  )

const installed = JSON.parse(
  await readFile('api/vendor/composer/installed.json', 'utf8'),
) as { dev: boolean }
if (installed.dev)
  throw new Error(
    'Lancer composer install --no-dev avant de préparer le paquet.',
  )

await rm('dist/hostinger', { recursive: true, force: true })
await mkdir('dist/hostinger/api', { recursive: true })
await cp('build/client', 'dist/hostinger', { recursive: true })
for (const path of [
  'index.php',
  '.htaccess',
  'src',
  'vendor',
  'bin',
  'migrations',
]) {
  if (existsSync(`api/${path}`))
    await cp(`api/${path}`, `dist/hostinger/api/${path}`, { recursive: true })
}

// L'instant où le build a lu le catalogue en ligne : une fois le site publié,
// `cron.php published` le note, et l'administration sait ce qui reste à publier.
// L'instantané versionné n'en a pas : il ne dit rien du catalogue en ligne.
if (process.env.CATALOG_URL) {
  const catalog = JSON.parse(
    await readFile('src/content/catalog.json', 'utf8'),
  ) as { generatedAt?: unknown }
  if (typeof catalog.generatedAt !== 'string')
    throw new Error('Catalogue en ligne sans instant de lecture (generatedAt).')
  await writeFile(
    'dist/hostinger/api/catalog-version.txt',
    `${catalog.generatedAt}\n`,
  )
}

const files = async (directory: string): Promise<string[]> => {
  const entries = await readdir(directory, { withFileTypes: true })
  const nested = await Promise.all(
    entries.map(entry =>
      entry.isDirectory()
        ? files(join(directory, entry.name))
        : [join(directory, entry.name)],
    ),
  )
  return nested.flat()
}

const paths = (await files('dist/hostinger')).sort()
const checksums = await Promise.all(
  paths.map(
    async path =>
      `${createHash('sha256')
        .update(await readFile(path))
        .digest('hex')}  ${relative('dist/hostinger', path)}`,
  ),
)
await writeFile('dist/hostinger/SHA256SUMS', `${checksums.join('\n')}\n`)
await writeFile(
  'dist/hostinger/deployment-manifest.txt',
  `${paths.map(path => relative('dist/hostinger', path)).join('\n')}\nSHA256SUMS\ndeployment-manifest.txt\n`,
)
console.log(`${paths.length} fichiers prêts dans dist/hostinger.`)
