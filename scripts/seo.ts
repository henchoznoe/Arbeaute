import { mkdir, readFile, writeFile } from 'node:fs/promises'
import { familyPath, hasFamilyPage } from '../src/lib/catalog/family.ts'
import { installTargets } from '../src/lib/config/pwa.ts'
import { siteConfig } from '../src/lib/config/site.ts'

/**
 * Fichiers que la version Next.js servait par des routes : sitemap, robots et
 * les deux manifestes d'application. Écrits après le build, dans le dossier
 * publié.
 *
 * Seule l'adresse de production est indexable. Le site de recette (domaine
 * temporaire Hostinger) reçoit un robots.txt qui interdit tout, en plus des
 * balises canoniques qui désignent déjà `www.arbeaute-bulle.ch`.
 */
const output = 'build/client'
const origin = process.env.SITE_ORIGIN || siteConfig.url
const indexable = origin === siteConfig.url

const catalog = JSON.parse(
  await readFile('src/content/catalog.json', 'utf8'),
) as {
  sitemap: { slug: string; lastModified: string }[]
  categories: { id: string; slug?: string; services: { slug: string }[] }[]
}

/** Une famille change quand l'un de ses soins change. */
const familyEntries = catalog.categories.filter(hasFamilyPage).map(family => ({
  path: familyPath(family),
  lastModified: catalog.sitemap
    .filter(entry =>
      family.services.some(service => service.slug === entry.slug),
    )
    .map(entry => entry.lastModified)
    .sort()
    .at(-1),
}))

const escapeXml = (value: string): string =>
  value.replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;')

// Les pages légales restent indexables mais hors du sitemap : leur place dans
// le budget d'exploration revient aux pages qui font venir du monde. Les pages
// fixes n'annoncent pas de date artificielle.
const entries: { path: string; lastModified?: string }[] = [
  { path: '' },
  { path: '/reservation' },
  { path: '/prestations' },
  { path: '/forfaits' },
  { path: '/institut' },
  { path: '/contact' },
  ...familyEntries,
  ...catalog.sitemap.map(entry => ({
    path: `/prestations/${entry.slug}`,
    lastModified: entry.lastModified,
  })),
]

const sitemap = `<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
${entries
  .map(
    entry =>
      `  <url>\n    <loc>${escapeXml(`${siteConfig.url}${entry.path}`)}</loc>${entry.lastModified ? `\n    <lastmod>${entry.lastModified}</lastmod>` : ''}\n  </url>`,
  )
  .join('\n')}
</urlset>
`

const robots = indexable
  ? `User-Agent: *\nAllow: /\n\nSitemap: ${siteConfig.url}/sitemap.xml\n`
  : 'User-Agent: *\nDisallow: /\n'

await writeFile(`${output}/sitemap.xml`, sitemap)
await writeFile(`${output}/robots.txt`, robots)
await writeFile(
  `${output}/manifest.webmanifest`,
  JSON.stringify(installTargets.public.manifest),
)
await mkdir(`${output}/admin`, { recursive: true })
await writeFile(
  `${output}/admin/manifest.webmanifest`,
  JSON.stringify(installTargets.admin.manifest),
)
console.log(
  `SEO : ${entries.length} adresses au sitemap, robots ${indexable ? 'ouvert' : 'fermé (recette)'}.`,
)
