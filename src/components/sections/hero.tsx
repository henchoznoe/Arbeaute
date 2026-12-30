import { Button } from '@/components/ui/button'
import { Link } from '@/components/ui/link'
import { contact } from '@/lib/constants/contact'

/**
 * Arzu, détourée, à même la couleur. La photo d'origine coupe le haut des
 * cheveux et l'épaule droite : l'image reste donc collée au haut et au bord
 * droit de la section, et l'épaule gauche se fond (`hero-portrait`).
 */
export const Hero = () => (
  <section className="relative isolate overflow-hidden bg-brand-soft pt-16">
    <svg
      aria-hidden="true"
      viewBox="0 0 1440 640"
      preserveAspectRatio="xMaxYMid slice"
      fill="none"
      className="absolute inset-x-0 top-16 bottom-0 -z-10 h-[calc(100%-4rem)] w-full text-primary"
    >
      <path
        d="M-20 560C160 604 480 632 670 572C800 530 760 306 836 246C900 196 990 210 980 290C970 366 850 360 846 270C842 150 1040 70 1200 90C1330 106 1400 180 1470 170"
        pathLength={1}
        stroke="currentColor"
        strokeWidth={2}
        className="fil-trace"
      />
    </svg>

    <div className="lg:px-6">
      <div className="mx-auto flex max-w-6xl flex-col-reverse lg:min-h-[min(40rem,50vw,calc(100svh-4rem))] lg:flex-row lg:items-center">
        <div className="px-5 pt-7 pb-10 sm:px-8 lg:w-[52%] lg:px-0 lg:py-16">
          <h1 className="font-heading text-display text-balance">
            Arzu prend soin de vous, à Bulle
          </h1>
          <p className="mt-4 max-w-md text-lg leading-relaxed text-foreground/80 md:mt-6">
            Votre institut de beauté : visage, ongles, sourcils, épilation. Sur
            rendez-vous, une personne à la fois.
          </p>
          <div
            data-primary-booking-cta
            className="mt-6 flex flex-wrap items-center gap-x-6 gap-y-2 md:mt-9"
          >
            <Button asChild size="lg">
              <Link href={contact.bookingUrl} data-attr="reserver-accueil">
                Prendre rendez-vous
              </Link>
            </Button>
            <Link
              href="/prestations"
              className="inline-flex min-h-11 items-center font-medium underline decoration-foreground/30 underline-offset-6 transition-colors hover:decoration-foreground"
            >
              Voir les prestations
            </Link>
          </div>
        </div>

        <img
          src="/images/arzu-detoure-1080.webp"
          srcSet="/images/arzu-detoure-640.webp 640w, /images/arzu-detoure-1080.webp 1080w"
          sizes="(min-width: 640px) 40rem, 100vw"
          alt={`${contact.owner}, esthéticienne`}
          width={1080}
          height={1080}
          fetchPriority="high"
          className="hero-portrait h-[42svh] max-h-96 w-full object-cover object-top sm:w-auto sm:self-end lg:absolute lg:top-16 lg:right-0 lg:-z-10 lg:h-[calc(100%-4rem)] lg:max-h-none"
        />
      </div>
    </div>
  </section>
)
