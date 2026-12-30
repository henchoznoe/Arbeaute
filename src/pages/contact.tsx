import { type ClientLoaderFunctionArgs, useLoaderData } from 'react-router'
import { PublicShell } from '@/components/layout/public-shell'
import { Button } from '@/components/ui/button'
import { Link } from '@/components/ui/link'
import { loadCatalog } from '@/lib/catalog/catalog.server'
import { liveOr } from '@/lib/catalog/live-catalog'
import type { PublicCatalog } from '@/lib/catalog/types'
import { createPageMetadata } from '@/lib/config/seo'
import { contact } from '@/lib/constants/contact'
import { summarizeOpeningHours } from '@/lib/reservation/opening-hours'

export const meta = () =>
  createPageMetadata({
    title: 'Contact et horaires à Bulle',
    description:
      'Institut Arbeauté, Place du marché 25 à Bulle. Horaires d’ouverture, téléphone et accès. Uniquement sur rendez-vous.',
    path: '/contact',
  })

/**
 * Les horaires viennent des disponibilités hebdomadaires de l'administration :
 * les modifier suffit, sans aucun texte à reprendre.
 */
const pick = ({ openingHours }: PublicCatalog) => ({ openingHours })

export const loader = async () => pick(await loadCatalog())

export const clientLoader = ({
  serverLoader,
}: ClientLoaderFunctionArgs): Promise<ReturnType<typeof pick>> =>
  liveOr(pick, () => serverLoader<typeof loader>())
clientLoader.hydrate = true as const

const ContactPage = () => {
  const { openingHours } = useLoaderData<typeof loader>()
  return (
    <PublicShell>
      <section className="px-5 pt-28 pb-16 sm:px-8 md:pt-36 md:pb-24 lg:px-6">
        <div className="mx-auto max-w-6xl">
          <h1 className="font-heading text-display">Contact</h1>
          <p className="mt-4 max-w-xl text-lg leading-relaxed text-muted-foreground">
            Arzu reçoit seulement sur rendez-vous. Si elle ne répond pas, elle
            est avec quelqu’un : réservez en ligne ou rappelez plus tard.
          </p>

          <div className="mt-10 grid gap-10 lg:mt-14 lg:grid-cols-[1fr_1.2fr] lg:gap-16">
            <div className="divide-y border-y">
              <div className="py-6">
                <h2 className="text-muted-foreground">Téléphone</h2>
                <a
                  href={`tel:${contact.phoneRaw}`}
                  data-attr="appeler-contact"
                  className="mt-1 inline-flex min-h-11 items-center font-heading text-title whitespace-nowrap underline-offset-6 hover:underline"
                >
                  {contact.phone}
                </a>
              </div>
              <div className="py-6">
                <h2 className="text-muted-foreground">Adresse</h2>
                <p className="mt-1 text-xl">{contact.address}</p>
                <a
                  href={contact.mapsDirectionsUrl}
                  data-attr="itineraire"
                  target="_blank"
                  rel="noopener noreferrer"
                  className="mt-1 inline-flex min-h-11 items-center font-medium text-primary underline decoration-primary/35 underline-offset-5 hover:decoration-primary"
                >
                  Itinéraire
                </a>
              </div>
              <div className="py-6">
                <h2 className="text-muted-foreground">Horaires</h2>
                <dl className="mt-2 text-lg">
                  {summarizeOpeningHours(openingHours).map(line => (
                    <div key={line.label} className="flex gap-6 py-1.5">
                      <dt className="w-44 shrink-0">{line.label}</dt>
                      <dd className="tabular-nums">
                        {line.hours.length > 0
                          ? line.hours.map(range => (
                              <span key={range} className="block">
                                {range}
                              </span>
                            ))
                          : 'Fermé'}
                      </dd>
                    </div>
                  ))}
                </dl>
              </div>
              <div className="py-6">
                <h2 className="text-muted-foreground">E-mail</h2>
                <a
                  href={`mailto:${contact.email}`}
                  data-attr="email-contact"
                  className="mt-1 inline-flex min-h-11 items-center text-xl underline-offset-6 hover:underline"
                >
                  {contact.email}
                </a>
              </div>
              <div data-primary-booking-cta className="py-6">
                <Button asChild size="lg">
                  <Link href={contact.bookingUrl} data-attr="reserver-contact">
                    Prendre rendez-vous
                  </Link>
                </Button>
              </div>
            </div>

            {/* La carte n'est chargée qu'à partir de `lg` : sur un téléphone,
                « Itinéraire » rend le même service sans faire intervenir un
                tiers. */}
            <iframe
              src={contact.mapsEmbed}
              title={`Carte : ${contact.name}, ${contact.address}`}
              loading="lazy"
              referrerPolicy="no-referrer-when-downgrade"
              className="hidden h-full min-h-120 w-full rounded-xl border lg:block"
            />
          </div>
        </div>
      </section>
    </PublicShell>
  )
}

export default ContactPage
