import { mkdir, writeFile } from 'node:fs/promises'
import { installTargets } from '../src/lib/config/pwa.ts'
import { siteConfig } from '../src/lib/config/site.ts'

/**
 * Fichiers que la version Next.js servait par des routes : robots et les deux
 * manifestes d'application. Écrits après le build, dans le dossier publié. Le
 * plan du site, lui, vient de l'API (`PublicPages.php`).
 *
 * Seule l'adresse de production est indexable. Le site de recette (domaine
 * temporaire Hostinger) reçoit un robots.txt qui interdit tout, en plus des
 * balises canoniques qui désignent déjà `www.arbeaute-bulle.ch`.
 */
const output = 'build/client'
const origin = process.env.SITE_ORIGIN || siteConfig.url
const indexable = origin === siteConfig.url

const robots = indexable
  ? `User-Agent: *\nAllow: /\n\nSitemap: ${siteConfig.url}/sitemap.xml\n`
  : 'User-Agent: *\nDisallow: /\n'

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
console.log(`SEO : robots ${indexable ? 'ouvert' : 'fermé (recette)'}.`)
