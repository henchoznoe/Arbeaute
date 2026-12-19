/** L'état d'un rendez-vous tel que `GET /api/me` le calcule. */
export type CustomerAppointmentState =
  'UPCOMING' | 'IN_PROGRESS' | 'PAST' | 'CANCELLED' | 'COMPLETED' | 'NO_SHOW'

export const customerAppointmentStateLabels = {
  UPCOMING: 'Rendez-vous confirmé',
  IN_PROGRESS: 'En cours',
  PAST: 'Rendez-vous passé',
  CANCELLED: 'Annulé',
  COMPLETED: 'Terminé',
  NO_SHOW: 'Absence',
} satisfies Record<CustomerAppointmentState, string>
