import { siteConfig } from '@/content/site'
import { pageMeta } from '@/lib/seo'

// Page d'attente du socle : remplacée par l'accueil réel en phase 4.
export const meta = () =>
  pageMeta({
    title: `${siteConfig.name} — Institut de beauté à Bulle`,
    description: 'Soins esthétiques et réservation en ligne à Bulle.',
    path: '/',
    index: false,
  })

export default function Home() {
  return (
    <main className="mx-auto max-w-xl px-6 py-24 text-center">
      <h1 className="font-heading text-4xl">{siteConfig.name}</h1>
      <p className="mt-4">Nouvelle version en préparation.</p>
    </main>
  )
}
