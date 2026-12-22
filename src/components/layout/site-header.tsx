import { Menu, X } from 'lucide-react'
import type { ReactNode } from 'react'
import { useState } from 'react'
import { useLocation } from 'react-router'
import { Button } from '@/components/ui/button'
import { Link } from '@/components/ui/link'
import { cn } from '@/lib/utils/cn'

interface SiteHeaderProps {
  links?: { href: string; label: string }[]
  actions?: ReactNode
  className?: string
}

export const SiteHeader = ({
  links = [],
  actions,
  className,
}: Readonly<SiteHeaderProps>) => {
  const [open, setOpen] = useState(false)
  const pathname = useLocation().pathname
  // La vitrine compte désormais plusieurs pages : sans repère, on ne sait plus
  // où l'on est. `/` ne vaut que pour lui-même, sinon toutes les pages
  // seraient actives en même temps.
  const isCurrent = (href: string): boolean =>
    href === '/' ? pathname === '/' : pathname.startsWith(href)

  return (
    <header
      className={cn(
        'fixed inset-x-0 top-0 z-50 h-16 border-b bg-background',
        className,
      )}
    >
      <div className="mx-auto grid h-full max-w-[75rem] grid-cols-[1fr_auto_1fr] items-center px-5 sm:px-8 lg:px-6">
        <Link href="/" className="justify-self-start font-heading text-2xl">
          Arbeauté
        </Link>

        <div className="justify-self-center">
          {links.length > 0 ? (
            <nav className="hidden items-center gap-6 font-medium lg:flex lg:gap-8">
              {links.map(link => (
                <Link
                  key={link.href}
                  href={link.href}
                  aria-current={isCurrent(link.href) ? 'page' : undefined}
                  className={cn(
                    'underline-offset-8 transition-colors hover:text-brand',
                    isCurrent(link.href) && 'text-brand underline decoration-2',
                  )}
                >
                  {link.label}
                </Link>
              ))}
            </nav>
          ) : null}
        </div>

        <div className="flex items-center justify-self-end gap-3">
          {actions}
          {links.length > 0 ? (
            <Button
              type="button"
              variant="ghost"
              size="icon"
              onClick={() => setOpen(value => !value)}
              aria-label={open ? 'Fermer le menu' : 'Ouvrir le menu'}
              aria-expanded={open}
              className="-mr-2.5 lg:hidden"
            >
              {open ? <X className="size-5" /> : <Menu className="size-5" />}
            </Button>
          ) : null}
        </div>
      </div>

      {open && links.length > 0 ? (
        <nav className="flex flex-col gap-1 border-t bg-background px-3 py-3 shadow-lg lg:hidden">
          {links.map(link => (
            <Link
              key={link.href}
              href={link.href}
              onClick={() => setOpen(false)}
              aria-current={isCurrent(link.href) ? 'page' : undefined}
              className={cn(
                'rounded-lg px-3 py-3 text-lg font-medium hover:bg-muted',
                isCurrent(link.href) && 'bg-brand-subtle text-brand-strong',
              )}
            >
              {link.label}
            </Link>
          ))}
        </nav>
      ) : null}
    </header>
  )
}
