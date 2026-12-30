import '@fontsource-variable/figtree'
import '@fontsource/marcellus'
import './styles.css'
import { useEffect } from 'react'
import {
  type ClientLoaderFunctionArgs,
  isRouteErrorResponse,
  Links,
  Meta,
  Outlet,
  Scripts,
  ScrollRestoration,
  useLoaderData,
  useLocation,
} from 'react-router'
import { Analytics } from '@/components/analytics/analytics'
import { useReportedRouteError } from '@/components/analytics/use-reported-route-error'
import { InstallPrompt } from '@/components/pwa/install-prompt'
import { ServiceWorkerRegistration } from '@/components/pwa/service-worker-registration'
import { JsonLd } from '@/components/seo/json-ld'
import { PublicError } from '@/components/ui/public-error'
import { SkipLink } from '@/components/ui/skip-link'
import { countPage } from '@/lib/api/visits'
import { loadCatalog } from '@/lib/catalog/catalog.server'
import { liveOr } from '@/lib/catalog/live-catalog'
import type { PublicCatalog } from '@/lib/catalog/types'
import { installTargets } from '@/lib/config/pwa'
import {
  createCatalogPriceRange,
  createLocalBusinessJsonLd,
} from '@/lib/config/seo'
import { siteConfig } from '@/lib/config/site'
import PublicNotFound from '@/pages/not-found'

/**
 * La fiche de l'institut (horaires réels, fourchette de prix), calculée au
 * build puis relue en direct.
 */
const pick = ({ openingHours, categories }: PublicCatalog) => {
  const priceRange = createCatalogPriceRange(
    categories.flatMap(category =>
      category.services
        .filter(service => service.priceNote !== '/ min')
        .map(service => service.priceCents),
    ),
  )
  return {
    business: createLocalBusinessJsonLd(openingHours, priceRange),
    // Lus par le pied de page, présent partout.
    openingHours,
  }
}

export const loader = async () => pick(await loadCatalog())

export const clientLoader = ({
  request,
  serverLoader,
}: ClientLoaderFunctionArgs): Promise<ReturnType<typeof pick>> =>
  // L'administration n'affiche rien du catalogue public.
  new URL(request.url).pathname.startsWith('/admin')
    ? serverLoader<typeof loader>()
    : liveOr(pick, () => serverLoader<typeof loader>())
clientLoader.hydrate = true as const

/**
 * Une fois par visite suffit. Et une relecture passerait par `serverLoader`,
 * qui n'a pas de fichier à lire hors des pages prérendues.
 */
export const shouldRevalidate = () => false

/**
 * Chrome émet `beforeinstallprompt` dès le chargement, souvent avant
 * l'hydratation de <InstallPrompt />. Ce script conserve l'évènement pour
 * que la bannière puisse encore déclencher l'installation.
 */
const captureInstallPrompt =
  "window.__pwaInstallPrompt=null;addEventListener('beforeinstallprompt',function(e){e.preventDefault();window.__pwaInstallPrompt=e;dispatchEvent(new Event('pwa:installable'))});"

export function Layout({ children }: { children: React.ReactNode }) {
  const data = useLoaderData<typeof loader>()
  return (
    <html
      lang={siteConfig.language}
      data-scroll-behavior="smooth"
      className="overflow-x-clip antialiased"
    >
      <head>
        <meta charSet="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1" />
        <meta name="theme-color" content={siteConfig.themeColor} />
        <meta name="application-name" content={siteConfig.shortName} />
        <meta name="author" content="Noé Henchoz" />
        <meta name="apple-mobile-web-app-capable" content="yes" />
        <meta name="mobile-web-app-capable" content="yes" />
        <meta
          name="apple-mobile-web-app-title"
          content={installTargets.public.appleTitle}
        />
        <meta name="apple-mobile-web-app-status-bar-style" content="default" />
        <link rel="manifest" href={installTargets.public.manifestPath} />
        <link
          rel="icon"
          href="/favicon/favicon-32x32.png"
          sizes="32x32"
          type="image/png"
        />
        <link
          rel="icon"
          href="/favicon/favicon-16x16.png"
          sizes="16x16"
          type="image/png"
        />
        <link rel="apple-touch-icon" href="/favicon/apple-touch-icon.png" />
        <link rel="shortcut icon" href="/favicon/favicon.ico" />
        <link
          rel="mask-icon"
          href="/favicon/safari-pinned-tab.svg"
          color={siteConfig.themeColor}
        />
        <Meta />
        <Links />
      </head>
      <body>
        <script
          // biome-ignore lint/security/noDangerouslySetInnerHtml: constante littérale, sans donnée externe.
          dangerouslySetInnerHTML={{ __html: captureInstallPrompt }}
        />
        {data ? <JsonLd data={data.business} /> : null}
        <SkipLink />
        {children}
        <InstallPrompt />
        {/* Ici et pas dans App : l'écran d'erreur remplace App. */}
        <Analytics />
        <ServiceWorkerRegistration />
        <ScrollRestoration />
        <Scripts />
      </body>
    </html>
  )
}

export default function App() {
  const { pathname } = useLocation()
  useEffect(() => countPage(pathname), [pathname])
  return <Outlet />
}

export function ErrorBoundary() {
  const error = useReportedRouteError()
  if (isRouteErrorResponse(error) && error.status === 404)
    return <PublicNotFound />
  return <PublicError reset={() => window.location.reload()} />
}
