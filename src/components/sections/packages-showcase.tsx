import { Button } from '@/components/ui/button'
import { Link } from '@/components/ui/link'
import type { PublicPackage } from '@/lib/catalog/types'
import { buildPackageReservationPath } from '@/lib/packages/deep-link'
import { formatPrice } from '@/lib/utils/format'

/** Une perle par séance, enfilées sur le fil. */
const SessionBeads = ({ count }: Readonly<{ count: number }>) => (
  <div aria-hidden="true" className="relative flex h-6 items-center">
    <span className="absolute inset-x-0 h-0.5 bg-primary/35" />
    <span className="relative flex w-full justify-around">
      {Array.from({ length: count }, (_, index) => index + 1).map(bead => (
        <span key={bead} className="size-3.5 rounded-full bg-primary" />
      ))}
    </span>
  </div>
)

export const PackagesShowcase = ({
  packages,
  compact = false,
}: Readonly<{ packages: PublicPackage[]; compact?: boolean }>) => {
  if (packages.length === 0)
    return compact ? null : (
      <section className="px-5 pb-20 sm:px-8 lg:px-6">
        <div className="mx-auto max-w-6xl">
          <p className="text-lg text-muted-foreground">
            Aucun forfait en ce moment. Les soins à la séance restent ouverts à
            la réservation.
          </p>
          <Button asChild className="mt-6">
            <Link href="/reservation">Réserver un soin</Link>
          </Button>
        </div>
      </section>
    )
  const visible = compact ? packages.slice(0, 2) : packages
  return (
    <section
      className={
        compact
          ? 'bg-brand-subtle px-5 py-16 sm:px-8 md:py-24 lg:px-6'
          : 'px-5 pb-20 sm:px-8 lg:px-6'
      }
    >
      <div className="mx-auto max-w-6xl">
        {compact ? (
          <div className="flex flex-wrap items-baseline justify-between gap-x-8 gap-y-2">
            <h2 className="font-heading text-title text-balance">
              Plusieurs séances, un seul prix
            </h2>
            {packages.length > visible.length ? (
              <Link
                href="/forfaits"
                className="inline-flex min-h-11 items-center font-medium underline decoration-foreground/30 underline-offset-6 hover:decoration-foreground"
              >
                Voir tous les forfaits
              </Link>
            ) : null}
          </div>
        ) : null}
        <div className="mt-10 grid gap-x-16 gap-y-14 lg:grid-cols-2">
          {visible.map(item => (
            <article key={item.id} className="flex flex-col">
              <SessionBeads count={item.sessionCount} />
              <h3 className="mt-6 font-heading text-2xl text-balance">
                {item.name.replace(' — ', ' : ')}
              </h3>
              {item.description ? (
                <p className="mt-3 leading-relaxed text-muted-foreground">
                  {item.description}
                </p>
              ) : null}
              <p className="mt-auto flex flex-wrap items-baseline pt-6 gap-x-3">
                <span className="font-heading text-3xl tabular-nums">
                  {formatPrice(item.priceCents)}
                </span>
                <span className="text-muted-foreground">
                  {item.sessionCount} séances, soit{' '}
                  {formatPrice(Math.round(item.priceCents / item.sessionCount))}{' '}
                  la séance
                </span>
              </p>
              <p className="mt-2 text-muted-foreground">
                Valable {item.validityMonths} mois dès le premier rendez-vous.
                Paiement sur place en 1, 2 ou 3 fois.
              </p>
              <Button asChild variant="outline" className="mt-6 self-start">
                <Link href={buildPackageReservationPath(item.slug)}>
                  Réserver ce forfait
                </Link>
              </Button>
            </article>
          ))}
        </div>
      </div>
    </section>
  )
}
