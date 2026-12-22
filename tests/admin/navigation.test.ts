import { describe, expect, it } from 'vitest'
import {
  getActiveAdminNavigationItem,
  getNewAppointmentHref,
} from '@/lib/admin/navigation'

describe('navigation de l’administration', () => {
  it.each([
    ['/admin', 'agenda'],
    ['/admin/appointments/appointment-1', 'agenda'],
    ['/admin/demandes', 'agenda'],
    ['/admin/conflits', 'agenda'],
    ['/admin/packages/credits', 'agenda'],
    ['/admin/customers', 'customers'],
    ['/admin/customers/customer-1', 'customers'],
    ['/admin/customer-packages/package-1', 'customers'],
    ['/admin/appointments/new', 'create'],
    ['/admin/settings', 'settings'],
    ['/admin/activity', 'settings'],
    ['/admin/availability', 'settings'],
    ['/admin/emails', 'settings'],
    ['/admin/packages/package-1', 'settings'],
    ['/admin/services/service-1', 'settings'],
  ])('allume le bon repère pour %s', (pathname, expected) => {
    expect(getActiveAdminNavigationItem(pathname)).toBe(expected)
  })

  it('garde le jour ouvert dans l’agenda', () => {
    expect(getNewAppointmentHref('2026-08-20', '2026-08-13')).toBe(
      '/admin/appointments/new?date=2026-08-20',
    )
  })

  it('retombe sur aujourd’hui quand la date manque ou n’existe pas', () => {
    expect(getNewAppointmentHref(null, '2026-08-13')).toBe(
      '/admin/appointments/new?date=2026-08-13',
    )
    expect(getNewAppointmentHref('2026-02-31', '2026-08-13')).toBe(
      '/admin/appointments/new?date=2026-08-13',
    )
  })
})
