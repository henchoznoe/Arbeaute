import { apiSend } from '@/lib/api/client'

/** Les réglages de l'agenda et de la réservation ; `ok: false` si rien n'est enregistré. */
export const saveAgendaSettings = async (
  visibleDays: number[],
): Promise<boolean> =>
  (
    await apiSend<{ ok: boolean }>('/api/admin/settings/agenda', {
      visibleDays,
    })
  )?.ok === true

export const saveBookingSettings = async (settings: {
  minBookingNoticeHours: number
  bookingHorizonMonths: number
  slotIntervalMinutes: number
  lateRequestsEnabled: boolean
  lateRequestFloorHours: number
}): Promise<boolean> =>
  (await apiSend<{ ok: boolean }>('/api/admin/settings/booking', settings))
    ?.ok === true
