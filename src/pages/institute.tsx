import { PublicShell } from '@/components/layout/public-shell'
import { Button } from '@/components/ui/button'
import { Image } from '@/components/ui/image'
import { Link } from '@/components/ui/link'
import { createPageMetadata } from '@/lib/config/seo'
import { bio, contact } from '@/lib/constants/contact'

export const meta = () =>
  createPageMetadata({
    title: 'Votre esthéticienne à Bulle',
    description:
      'Arzu Yurdakul, esthéticienne diplômée, vous reçoit seule et sur rendez-vous dans son institut au cœur de Bulle. Une personne à la fois.',
    path: '/institut',
  })

const visit = [
  {
    title: 'Vous réservez',
    body: 'En ligne ou par téléphone. L’heure est à vous, et la confirmation arrive par e-mail.',
  },
  {
    title: 'Arzu vous reçoit',
    body: 'Du premier conseil au dernier geste. Personne ne reprend le soin en cours de route.',
  },
  {
    title: 'Vous payez sur place',
    body: 'Rien n’est demandé à la réservation. Un forfait peut se payer en deux ou trois fois.',
  },
]

const linkClass =
  'inline-flex min-h-11 items-center font-medium underline decoration-foreground/30 underline-offset-6 hover:decoration-foreground'

const InstitutePage = () => (
  <PublicShell>
    <section className="px-5 pt-26 pb-14 sm:px-8 md:pt-32 md:pb-20 lg:px-6">
      <div className="mx-auto grid max-w-6xl gap-8 md:grid-cols-2 md:items-center md:gap-14 lg:gap-20">
        <div>
          <h1 className="font-heading text-display text-balance">
            Une seule personne s’occupe de vous
          </h1>
          <p className="mt-4 max-w-lg text-lg leading-relaxed text-muted-foreground md:mt-6">
            {contact.name} est l’institut d’{contact.owner}, à deux pas de la
            place du marché. Elle y travaille seule et ne reçoit que sur
            rendez-vous.
          </p>
          <div
            data-primary-booking-cta
            className="mt-6 flex flex-wrap items-center gap-x-6 gap-y-2 md:mt-9"
          >
            <Button asChild size="lg">
              <Link href={contact.bookingUrl} data-attr="reserver-institut">
                Prendre rendez-vous
              </Link>
            </Button>
            <Link href="/prestations" className={linkClass}>
              Voir les prestations
            </Link>
          </div>
        </div>
        <Image
          src="/arzu.jpeg"
          alt={`${contact.owner}, esthéticienne diplômée`}
          width={1080}
          height={1350}
          sizes="(min-width: 768px) 45vw, 100vw"
          priority
          className="aspect-4/5 w-full rounded-xl object-cover object-top"
        />
      </div>
    </section>

    <section className="bg-brand-soft px-5 py-14 sm:px-8 md:py-20 lg:px-6">
      <div className="mx-auto max-w-6xl">
        <h2 className="font-heading text-title">
          Comment se passe votre visite
        </h2>
        {/* Le fil relie les trois moments : debout sur un téléphone, couché
            sur un ordinateur. */}
        <ol className="mt-8 md:mt-12 md:grid md:grid-cols-3">
          {visit.map((moment, index) => (
            <li
              key={moment.title}
              className="relative pb-8 pl-9 last:pb-0 md:pt-9 md:pr-10 md:pb-0 md:pl-0"
            >
              {index < visit.length - 1 ? (
                <span
                  aria-hidden="true"
                  className="absolute top-3 bottom-0 left-1.5 w-0.5 translate-y-1 bg-primary md:top-1.5 md:right-0 md:bottom-auto md:left-0 md:h-0.5 md:w-full md:translate-y-0"
                />
              ) : null}
              <span
                aria-hidden="true"
                className="absolute top-2 left-0 size-3.5 rounded-full bg-primary md:top-0"
              />
              <h3 className="text-xl font-medium">{moment.title}</h3>
              <p className="mt-2 max-w-sm leading-relaxed text-foreground/80">
                {moment.body}
              </p>
            </li>
          ))}
        </ol>
      </div>
    </section>

    <section className="px-5 py-14 sm:px-8 md:py-24 lg:px-6">
      <div className="mx-auto max-w-3xl">
        <blockquote className="font-heading text-xl leading-relaxed text-pretty md:text-2xl md:leading-relaxed">
          « {bio} »
        </blockquote>
        <h2 className="mt-12 font-heading text-title">
          Des formations qui continuent
        </h2>
        <p className="mt-4 text-lg leading-relaxed text-muted-foreground">
          Laser Erbium, endosphères, microblading : chaque appareil et chaque
          technique demandent une formation, et elles se renouvellent. C’est ce
          qui permet de dire aussi quand un soin n’est pas indiqué.
        </p>
        <h2 className="mt-12 font-heading text-title">Venir à l’institut</h2>
        <p className="mt-4 text-lg leading-relaxed text-muted-foreground">
          {contact.address}. Seulement sur rendez-vous : sans réservation, Arzu
          est sans doute avec quelqu’un.
        </p>
        <Link href="/contact" className={`${linkClass} mt-3`}>
          Horaires et itinéraire
        </Link>
      </div>
    </section>
  </PublicShell>
)

export default InstitutePage
