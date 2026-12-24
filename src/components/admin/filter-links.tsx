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
  <nav aria-label={label} className="mt-4 flex flex-wrap gap-2">
    {Object.entries(options).map(([key, name]) => (
      <Link
        key={key}
        href={href(key)}
        preventScrollReset
        aria-current={current === key ? 'page' : undefined}
        className={cn(
          'inline-flex min-h-11 items-center rounded-lg border px-4 font-medium transition-colors',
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
