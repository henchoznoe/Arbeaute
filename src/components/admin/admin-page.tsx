import { ChevronLeft, ChevronRight } from 'lucide-react'
import type { ComponentProps, ReactNode } from 'react'
import { Link } from '@/components/ui/link'
import { MAIN_CONTENT_ID } from '@/components/ui/skip-link'
import { cn } from '@/lib/utils/cn'

/**
 * La coquille commune des pages d'administration : une colonne de lecture, et
 * toute la largeur pour l'agenda. Les squelettes lisent les mêmes largeurs,
 * pour que la page ne saute pas quand le contenu arrive.
 */
export const ADMIN_PAGE_WIDTH = 'max-w-3xl'
export const ADMIN_WIDE_WIDTH = 'max-w-[90rem]'

export const AdminPage = ({
  children,
  wide = false,
}: Readonly<{ children: ReactNode; wide?: boolean }>) => (
  <main
    id={MAIN_CONTENT_ID}
    className={cn(
      'mx-auto w-full min-w-0 px-4 pt-4 pb-12 sm:px-8 sm:pt-8 sm:pb-16',
      wide ? ADMIN_WIDE_WIDTH : ADMIN_PAGE_WIDTH,
    )}
  >
    {children}
  </main>
)

export const AdminPageHeader = ({
  title,
  backHref,
  backLabel,
  description,
  aside,
}: Readonly<{
  title: string
  /** La page au-dessus de celle-ci, nommée : jamais un « Retour » tout court. */
  backHref?: string
  backLabel?: string
  description?: ReactNode
  /** Bouton ou statut posé à droite du titre. */
  aside?: ReactNode
}>) => (
  <header>
    {backHref && backLabel ? (
      <Link
        href={backHref}
        className="-ml-1 inline-flex min-h-11 items-center gap-1 text-muted-foreground underline-offset-4 hover:text-foreground hover:underline"
      >
        <ChevronLeft className="size-4" aria-hidden="true" /> {backLabel}
      </Link>
    ) : null}
    <div className="flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
      <h1 className="min-w-0 font-heading text-title text-balance wrap-anywhere">
        {title}
      </h1>
      {aside}
    </div>
    {description ? (
      <p className="mt-2 max-w-2xl text-lg leading-relaxed text-muted-foreground">
        {description}
      </p>
    ) : null}
  </header>
)

/** Un bloc de page : un titre et de l'air, jamais une carte. */
export const AdminSection = ({
  title,
  description,
  aside,
  children,
  className,
}: Readonly<{
  title: string
  description?: ReactNode
  aside?: ReactNode
  children?: ReactNode
  className?: string
}>) => (
  <section className={cn('mt-12', className)}>
    <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
      <h2 className="font-heading text-2xl text-balance">{title}</h2>
      {aside}
    </div>
    {description ? (
      <p className="mt-1.5 max-w-2xl leading-relaxed text-muted-foreground">
        {description}
      </p>
    ) : null}
    {children ? <div className="mt-5">{children}</div> : null}
  </section>
)

/** Une liste de lignes séparées d'un filet, jamais de cartes. */
export const rowListClass = 'divide-y border-y'

/** Une ligne d'action : un verbe, et ce qu'il fait si le verbe ne suffit pas. */
export const actionRowClass =
  'group flex min-h-14 w-full items-center gap-3 py-3 text-left font-medium underline-offset-4 disabled:opacity-60 [&_svg]:size-5 [&_svg]:shrink-0 [&_svg]:text-primary'

/** Une ligne qui ouvre une page. */
export const LinkRow = ({
  href,
  title,
  detail,
  aside,
}: Readonly<{
  href: string
  title: ReactNode
  detail?: ReactNode
  aside?: ReactNode
}>) => (
  <Link href={href} className="group flex min-h-16 items-center gap-3 py-3.5">
    <span className="min-w-0 flex-1">
      <span className="block text-lg leading-snug font-medium wrap-anywhere decoration-primary/50 underline-offset-4 group-hover:underline">
        {title}
      </span>
      {detail ? (
        <span className="mt-0.5 block leading-snug text-muted-foreground">
          {detail}
        </span>
      ) : null}
    </span>
    {aside}
    <ChevronRight
      className="size-5 shrink-0 text-muted-foreground"
      aria-hidden="true"
    />
  </Link>
)

const noticeTones = {
  success: 'bg-success-subtle text-success-strong',
  warning: 'bg-warning-soft text-warning-strong',
  danger: 'bg-destructive/10 text-destructive',
  info: 'bg-brand-subtle',
} as const

/** Un message posé dans la page : ce qui vient de se passer, ou à savoir. */
export const Notice = ({
  tone = 'info',
  className,
  ...props
}: ComponentProps<'div'> & { tone?: keyof typeof noticeTones }) => (
  <div
    role={tone === 'danger' ? 'alert' : tone === 'info' ? undefined : 'status'}
    className={cn(
      'rounded-lg px-4 py-3.5 leading-relaxed',
      noticeTones[tone],
      className,
    )}
    {...props}
  />
)

/** Une case (ou un choix) à cocher avec ce qu'elle change, dit en une phrase. */
export const CheckRow = ({
  label,
  help,
  helpId,
  className,
  type = 'checkbox',
  ...props
}: Omit<ComponentProps<'input'>, 'type'> & {
  type?: 'checkbox' | 'radio'
  label: ReactNode
  help?: ReactNode
  helpId?: string
}) => (
  <label
    className={cn(
      'flex min-h-12 cursor-pointer items-start gap-3 py-3',
      className,
    )}
  >
    <input
      type={type}
      aria-describedby={helpId}
      className="mt-0.5 size-5 shrink-0 accent-primary"
      {...props}
    />
    <span className="min-w-0">
      <span className="font-medium">{label}</span>
      {help ? (
        <span
          id={helpId}
          className="mt-0.5 block text-sm leading-relaxed text-muted-foreground"
        >
          {help}
        </span>
      ) : null}
    </span>
  </label>
)
