import { useRouteLoaderData } from 'react-router'
import { RecordingChoiceButton } from '@/components/analytics/recording-choice-button'
import { InstallAppButton } from '@/components/pwa/install-app-button'
import { Button } from '@/components/ui/button'
import { Link } from '@/components/ui/link'
import { FacebookIcon, InstagramIcon } from '@/components/ui/social-icons'
import { contact } from '@/lib/constants/contact'
import { summarizeOpeningHours } from '@/lib/reservation/opening-hours'
import type { loader as rootLoader } from '@/root'

const socials = [
  { Icon: InstagramIcon, href: contact.social.instagram, label: 'Instagram' },
  { Icon: FacebookIcon, href: contact.social.facebook, label: 'Facebook' },
]

const pages = [
  { href: '/prestations', label: 'Prestations' },
  { href: '/forfaits', label: 'Forfaits' },
  { href: '/institut', label: 'L’institut' },
  { href: '/contact', label: 'Contact' },
  { href: '/mes-rendez-vous', label: 'Mes rendez-vous' },
]

const legal = [
  { href: '/politique-de-confidentialite', label: 'Confidentialité' },
  { href: '/mentions-legales', label: 'Mentions légales' },
  { href: '/conditions-generales', label: 'Conditions générales' },
  { href: '/admin/login', label: 'Administration' },
]

const linkClass =
  'inline-flex min-h-11 items-center underline-offset-4 hover:underline'

/** Où, quand, comment joindre Arzu : ce qu'on cherche en bas d'un site de salon. */
export function Footer() {
  const root = useRouteLoaderData<typeof rootLoader>('root')
  const hours = summarizeOpeningHours(root?.openingHours ?? [])

  return (
    <footer className="bg-primary px-5 pt-14 pb-8 text-primary-foreground sm:px-8 md:pt-20 lg:px-6">
      <div className="mx-auto max-w-6xl">
        <div className="grid gap-10 sm:grid-cols-2 lg:grid-cols-[1.3fr_1fr_auto] lg:gap-16">
          <div>
            <p className="font-heading text-title">
              Place du marché 25
              <br />
              1630 Bulle
            </p>
            <p className="mt-4 flex flex-wrap gap-x-6">
              <a
                href={`tel:${contact.phoneRaw}`}
                data-attr="appeler-pied"
                className={linkClass}
              >
                {contact.phone}
              </a>
              <a
                href={`mailto:${contact.email}`}
                data-attr="email-pied"
                className={linkClass}
              >
                {contact.email}
              </a>
            </p>
            <Button asChild variant="inverse" size="lg" className="mt-4">
              <Link href={contact.bookingUrl} data-attr="reserver-pied">
                Prendre rendez-vous
              </Link>
            </Button>
          </div>

          <div>
            <h2 className="font-heading text-xl">Horaires</h2>
            <dl className="mt-3">
              {hours.map(line => (
                <div key={line.label} className="flex gap-4 py-1.5">
                  <dt className="w-28 shrink-0">{line.label}</dt>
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

          <nav
            aria-label="Pages du site"
            className="grid grid-cols-2 gap-x-6 sm:flex sm:flex-col"
          >
            {pages.map(page => (
              <Link key={page.href} href={page.href} className={linkClass}>
                {page.label}
              </Link>
            ))}
          </nav>
        </div>

        <div className="mt-12 flex flex-wrap items-center gap-x-6 border-t border-primary-foreground/20 pt-5 text-sm text-primary-foreground/85">
          {socials.map(social => (
            <a
              key={social.label}
              href={social.href}
              data-attr="reseau-social"
              target="_blank"
              rel="noopener noreferrer"
              className={`${linkClass} gap-2`}
            >
              <social.Icon className="size-4" />
              {social.label}
            </a>
          ))}
          {legal.map(page => (
            <Link key={page.href} href={page.href} className={linkClass}>
              {page.label}
            </Link>
          ))}
          <RecordingChoiceButton className="px-0 text-sm font-normal text-primary-foreground/85" />
          <InstallAppButton className="px-0 font-normal text-primary-foreground/85" />
        </div>
        <p className="mt-3 text-sm text-primary-foreground/70">
          © {new Date().getFullYear()} {contact.name}. Créé par{' '}
          <a
            href="https://henchoznoe.ch/"
            target="_blank"
            rel="noopener noreferrer"
            className="underline underline-offset-4"
          >
            Noé Henchoz
          </a>
        </p>
      </div>
    </footer>
  )
}
