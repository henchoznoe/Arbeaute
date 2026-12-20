import { lazy } from 'react'
import { adminMeta } from '@/lib/admin/meta'
import { adminGet } from '@/lib/api/admin'

const screen = () => import('@/screens/admin/settings-booking')

export const meta = () => adminMeta('Règles de réservation')

/** Ce que renvoie `GET /api/admin/settings/booking`. */
export interface BookingSettingsResponse {
  settings: {
    minBookingNoticeHours: number
    bookingHorizonMonths: number
    slotIntervalMinutes: number
    lateRequestsEnabled: boolean
    lateRequestFloorHours: number
  }
}

export const clientLoader = async () =>
  (
    await Promise.all([
      adminGet<BookingSettingsResponse>('/api/admin/settings/booking'),
      screen(),
    ])
  )[0]

const Screen = lazy(screen)

export default function AdminRoute() {
  return <Screen />
}
