import { Link } from '@/components/ui/link'
import { cn } from '@/lib/utils/cn'

/** Une rangée de filtres : des liens, pour que l'adresse garde le choix. */
export const FilterLinks = ({
  label,
  options,
  current,
  href,
}: Readonly<{
  label: string
  options: Record<string, string>
  current: string
  href: (key: string) => string
}>) => (
  // Sur téléphone, une ligne qui défile : la liste reste visible sans descendre.
  <nav
    aria-label={label}
    className="-mx-4 mt-4 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:px-0"
  >
    {Object.entries(options).map(([key, name]) => (
      <Link
        key={key}
        href={href(key)}
        preventScrollReset
        aria-current={current === key ? 'page' : undefined}
        className={cn(
          'inline-flex min-h-11 shrink-0 items-center rounded-lg border px-4 font-medium transition-colors',
          current === key
            ? 'border-primary bg-brand-soft'
            : 'border-input bg-card hover:bg-muted',
        )}
      >
        {name}
      </Link>
    ))}
  </nav>
)
