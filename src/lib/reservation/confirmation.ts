import { contact } from '@/lib/constants/contact'

export interface ConfirmationAppointment {
  /**
   * Le libellé complet, groupe compris — voir `formatServiceLabel`. Le nom seul
   * est ambigu : trois groupes proposent une prestation « Visage ». L'heure ne
   * sert que s'il y a plusieurs soins.
   */
  services: { serviceLabel: string; timeLabel?: string }[]
  dateLabel: string
  startsAt: string
  endsAt: string
}

const formatCalendarDate = (value: string): string =>
  new Date(value).toISOString().replaceAll(/[-:]/g, '').replace('.000', '')

const describeAppointment = ({
  services,
  dateLabel,
}: Pick<ConfirmationAppointment, 'services' | 'dateLabel'>): string =>
  [
    ...(services.length > 1
      ? [
          'Soins :',
          ...services.map(
            service => `${service.timeLabel} ${service.serviceLabel}`,
          ),
        ]
      : services.map(service => `Soin : ${service.serviceLabel}`)),
    `Horaire : ${dateLabel}`,
  ].join('\n')

export const createAppointmentDetails = (
  appointments: Pick<ConfirmationAppointment, 'services' | 'dateLabel'>[],
): string =>
  [
    `Rendez-vous chez ${contact.name}`,
    ...appointments.map(describeAppointment),
    [
      `Adresse : ${contact.address}`,
      `Téléphone : ${contact.phone}`,
      `Mes rendez-vous : ${contact.website}/mes-rendez-vous`,
    ].join('\n'),
  ].join(appointments.length > 1 ? '\n\n' : '\n')

export const createGoogleCalendarUrl = ({
  services,
  startsAt,
  endsAt,
}: Omit<ConfirmationAppointment, 'dateLabel'>): string => {
  const parameters = new URLSearchParams({
    action: 'TEMPLATE',
    text: `${services.map(service => service.serviceLabel).join(' + ')} — ${contact.name}`,
    dates: `${formatCalendarDate(startsAt)}/${formatCalendarDate(endsAt)}`,
    details: `Rendez-vous chez ${contact.name}.\nTéléphone : ${contact.phone}\nMes rendez-vous : ${contact.website}/mes-rendez-vous`,
    location: contact.address,
  })

  return `https://calendar.google.com/calendar/render?${parameters.toString()}`
}
