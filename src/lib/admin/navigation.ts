import { isDateKey } from '@/lib/reservation/time'

export type AdminNavigationItem = 'agenda' | 'customers' | 'create' | 'settings'

export const ADMIN_AGENDA_DATE_EVENT = 'admin-agenda-date-change'

const SETTINGS_PATHS = [
  '/admin/settings',
  '/admin/data',
  '/admin/availability',
  '/admin/emails',
  '/admin/services',
  '/admin/packages',
  '/admin/activity',
  '/admin/bilan',
  '/admin/visites',
]

/**
 * Les demandes, les superpositions et les séances à décider s'ouvrent depuis
 * l'agenda : c'est lui qui reste allumé.
 */
export const getActiveAdminNavigationItem = (
  pathname: string,
): AdminNavigationItem => {
  if (pathname.startsWith('/admin/packages/credits')) return 'agenda'
  if (
    pathname.startsWith('/admin/customers') ||
    pathname.startsWith('/admin/recontacter') ||
    pathname.startsWith('/admin/customer-packages')
  )
    return 'customers'
  if (pathname === '/admin/appointments/new') return 'create'
  if (SETTINGS_PATHS.some(path => pathname.startsWith(path))) return 'settings'
  return 'agenda'
}

export const getNewAppointmentHref = (
  requestedDate: string | null | undefined,
  fallbackDate: string,
): string => {
  const date =
    requestedDate && isDateKey(requestedDate) ? requestedDate : fallbackDate
  return `/admin/appointments/new?date=${date}`
}
