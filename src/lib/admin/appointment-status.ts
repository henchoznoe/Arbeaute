import type { AppointmentStatus } from '@/lib/admin/types'

/**
 * Un rendez-vous confirmé est la règle : il ne porte pas d'étiquette. Seul ce
 * qui sort de l'ordinaire se signale.
 */
export const unusualStatus: Partial<
  Record<AppointmentStatus, { label: string; variant: 'neutral' | 'danger' }>
> = {
  CANCELLED: { label: 'Annulé', variant: 'neutral' },
  NO_SHOW: { label: 'Absence', variant: 'danger' },
}
