import { LoaderCircle } from 'lucide-react'
import type { ReactNode } from 'react'
import { useNavigation } from 'react-router'
import { Button } from '@/components/ui/button'
import { Link } from '@/components/ui/link'

/**
 * Une flèche de semaine qui montre clairement que la navigation a commencé.
 *
 * Changer de semaine relit l'agenda à l'API. Pendant ce temps, le routeur
 * garde l'écran précédent tel quel : rien ne bougeait, et le réflexe était de
 * recliquer. La navigation en cours vers l'adresse de ce lien remplace
 * immédiatement la flèche par une roue, et un message reste visible au-dessus
 * de la barre du bas sur mobile.
 */

const Arrow = ({
  children,
  href,
}: Readonly<{ children: ReactNode; href: string }>) => {
  const navigation = useNavigation()
  const target = navigation.location
  const pending =
    navigation.state === 'loading' &&
    target !== undefined &&
    `${target.pathname}${target.search}` === href

  return (
    <>
      <span aria-hidden="true" className="grid size-5 place-items-center">
        {pending ? (
          <LoaderCircle className="size-5 animate-spin text-primary" />
        ) : (
          children
        )}
      </span>
      {pending ? (
        <span
          role="status"
          aria-live="polite"
          className="pointer-events-none fixed inset-x-4 bottom-[calc(var(--admin-nav-height,5.25rem)+1rem)] z-[60] mx-auto flex min-h-12 max-w-sm items-center justify-center gap-2 rounded-2xl border bg-foreground px-4 py-3 text-sm font-semibold text-background shadow-xl md:bottom-auto md:top-20"
        >
          <LoaderCircle className="size-5 animate-spin" />
          Chargement de la semaine…
        </span>
      ) : null}
    </>
  )
}

export const AdminWeekLink = ({
  children,
  href,
  label,
  variant = 'ghost',
}: Readonly<{
  children: ReactNode
  href: string
  label: string
  variant?: 'ghost' | 'outline'
}>) => (
  <Button asChild variant={variant} size="icon">
    <Link href={href} aria-label={label}>
      <Arrow href={href}>{children}</Arrow>
    </Link>
  </Button>
)
