import '@fontsource-variable/fraunces/wght.css'
import '@fontsource-variable/geist'
import './styles.css'
import { Links, Meta, Outlet, Scripts, ScrollRestoration } from 'react-router'
import { siteConfig } from '@/content/site'

export function Layout({ children }: { children: React.ReactNode }) {
  return (
    <html lang={siteConfig.language}>
      <head>
        <meta charSet="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1" />
        <meta name="theme-color" content={siteConfig.themeColor} />
        <link rel="icon" href="/favicon/favicon.ico" sizes="any" />
        <link rel="apple-touch-icon" href="/favicon/apple-touch-icon.png" />
        <Meta />
        <Links />
      </head>
      <body className="min-h-dvh bg-stone-50 font-sans text-stone-900 antialiased">
        {children}
        <ScrollRestoration />
        <Scripts />
      </body>
    </html>
  )
}

export default function App() {
  return <Outlet />
}

export function ErrorBoundary() {
  return (
    <main className="mx-auto max-w-xl px-6 py-24 text-center">
      <h1 className="font-heading text-3xl">
        Cette page n’a pas pu s’afficher
      </h1>
      <p className="mt-4">Réessayez dans un instant ou revenez à l’accueil.</p>
      <a className="mt-8 inline-block underline" href="/">
        Revenir à l’accueil
      </a>
    </main>
  )
}
