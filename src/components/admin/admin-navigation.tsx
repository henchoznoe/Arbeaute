import {
  CalendarDays,
  type LucideIcon,
  Plus,
  Settings2,
  UsersRound,
} from 'lucide-react'
import { type ReactNode, useEffect, useRef, useState } from 'react'
import { useLocation, useSearchParams } from 'react-router'
import { ADMIN_WIDE_WIDTH } from '@/components/admin/admin-page'
import { Button } from '@/components/ui/button'
import { Link } from '@/components/ui/link'
import {
  ADMIN_AGENDA_DATE_EVENT,
  type AdminNavigationItem,
  getActiveAdminNavigationItem,
  getNewAppointmentHref,
} from '@/lib/admin/navigation'
import { getLocalDateKey } from '@/lib/reservation/time'
import { cn } from '@/lib/utils/cn'

/**
 * Le dégagement du bas de page suit la hauteur réelle de la barre : la zone
 * sûre des iPhone et un libellé agrandi ne cachent jamais la fin d'un écran.
 */
export const AdminContent = ({
  children,
}: Readonly<{ children: ReactNode }>) => {
  const { pathname } = useLocation()
  if (pathname === '/admin/login') return <div>{children}</div>
  return (
    <div
      className="md:[--admin-nav-height:0px]"
      style={{
        paddingBottom:
          'var(--admin-nav-height, calc(4.5rem + env(safe-area-inset-bottom)))',
      }}
    >
      {children}
    </div>
  )
}

export const AdminNavigation = ({
  attentionBadge,
}: Readonly<{
  /** Le nombre de choses à régler, posé sur « Agenda » où elles s'affichent. */
  attentionBadge?: ReactNode
}>) => {
  const { pathname } = useLocation()
  const [searchParams] = useSearchParams()
  const active = getActiveAdminNavigationItem(pathname)
  const fallbackDate = getLocalDateKey(new Date())
  const [agendaDate, setAgendaDate] = useState(
    searchParams.get('date') ?? fallbackDate,
  )
  const barRef = useRef<HTMLElement>(null)

  useEffect(() => {
    setAgendaDate(searchParams.get('date') ?? fallbackDate)
  }, [fallbackDate, searchParams])

  useEffect(() => {
    const updateDate = (event: Event) => {
      if (event instanceof CustomEvent && typeof event.detail === 'string')
        setAgendaDate(event.detail)
    }
    window.addEventListener(ADMIN_AGENDA_DATE_EVENT, updateDate)
    return () => window.removeEventListener(ADMIN_AGENDA_DATE_EVENT, updateDate)
  }, [])

  useEffect(() => {
    const bar = barRef.current
    if (!bar) return
    const publishHeight = () => {
      document.documentElement.style.setProperty(
        '--admin-nav-height',
        `${bar.offsetHeight}px`,
      )
    }
    publishHeight()
    const observer = new ResizeObserver(publishHeight)
    observer.observe(bar)
    return () => {
      observer.disconnect()
      document.documentElement.style.removeProperty('--admin-nav-height')
    }
  }, [])

  const createHref = getNewAppointmentHref(agendaDate, fallbackDate)
  const items: {
    key: AdminNavigationItem
    label: string
    href: string
    icon: LucideIcon
  }[] = [
    { key: 'agenda', label: 'Agenda', href: '/admin', icon: CalendarDays },
    {
      key: 'customers',
      label: 'Clients',
      href: '/admin/customers',
      icon: UsersRound,
    },
    { key: 'create', label: 'Ajouter', href: createHref, icon: Plus },
    {
      key: 'settings',
      label: 'Réglages',
      href: '/admin/settings',
      icon: Settings2,
    },
  ]

  return (
    <>
      <header className="sticky top-0 z-50 hidden h-16 border-b bg-background md:block">
        <div
          className={cn(
            'mx-auto flex h-full items-center gap-8 px-8',
            ADMIN_WIDE_WIDTH,
          )}
        >
          <Link href="/admin" className="font-heading text-2xl">
            Arbeauté
          </Link>
          <nav
            aria-label="Administration, en haut de page"
            className="flex items-center gap-7 font-medium"
          >
            {items
              .filter(item => item.key !== 'create')
              .map(item => (
                <Link
                  key={item.key}
                  href={item.href}
                  aria-current={active === item.key ? 'page' : undefined}
                  className={cn(
                    'relative inline-flex min-h-11 items-center underline-offset-8 transition-colors hover:text-brand',
                    active === item.key && 'text-brand underline decoration-2',
                  )}
                >
                  {item.label}
                  {item.key === 'agenda' ? attentionBadge : null}
                </Link>
              ))}
          </nav>
          {active === 'create' ? null : (
            <Button asChild className="ml-auto">
              <Link href={createHref}>
                <Plus className="size-4" /> Ajouter un rendez-vous
              </Link>
            </Button>
          )}
        </div>
      </header>

      <nav
        ref={barRef}
        aria-label="Administration, barre du bas"
        className="fixed inset-x-0 bottom-0 z-50 border-t bg-background pb-[env(safe-area-inset-bottom)] md:hidden"
      >
        <div className="mx-auto grid max-w-lg grid-cols-4">
          {items.map(item => {
            const Icon = item.icon
            const isActive = active === item.key
            return (
              <Link
                key={item.key}
                href={item.href}
                aria-current={isActive ? 'page' : undefined}
                className={cn(
                  'flex min-h-[4.5rem] flex-col items-center justify-center gap-1 text-sm',
                  isActive
                    ? 'font-medium text-primary'
                    : 'text-muted-foreground',
                )}
              >
                <span
                  className={cn(
                    'relative grid h-8 w-11 place-items-center rounded-lg',
                    item.key === 'create'
                      ? 'bg-primary text-primary-foreground'
                      : isActive && 'bg-brand-soft',
                  )}
                >
                  <Icon className="size-5" />
                  {item.key === 'agenda' ? attentionBadge : null}
                </span>
                {item.label}
              </Link>
            )
          })}
        </div>
      </nav>
    </>
  )
}
