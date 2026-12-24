import { Button } from '@/components/ui/button'
import { Link } from '@/components/ui/link'

/** D'une page à l'autre d'une liste, du plus récent au plus ancien. */
export const PageNav = ({
  label,
  page,
  totalPages,
  href,
}: Readonly<{
  label: string
  page: number
  totalPages: number
  href: (page: number) => string
}>) =>
  totalPages > 1 ? (
    <nav
      aria-label={label}
      className="mt-8 flex items-center justify-between gap-3"
    >
      {page > 1 ? (
        <Button asChild variant="outline">
          <Link href={href(page - 1)}>Plus récent</Link>
        </Button>
      ) : (
        <span />
      )}
      <span className="text-muted-foreground tabular-nums">
        {page} sur {totalPages}
      </span>
      {page < totalPages ? (
        <Button asChild variant="outline">
          <Link href={href(page + 1)}>Plus ancien</Link>
        </Button>
      ) : (
        <span />
      )}
    </nav>
  ) : null
