import { describe, expect, it } from 'vitest'
import { contact } from '@/lib/constants/contact'
import {
  createAppointmentDetails,
  createGoogleCalendarUrl,
} from '@/lib/reservation/confirmation'

const appointment = {
  services: [
    { serviceLabel: 'Soins visage — Soin visage bio', timeLabel: '08:00' },
  ],
  dateLabel: 'lundi 10 août 2026 à 08:00',
  startsAt: '2026-08-10T06:00:00.000Z',
  endsAt: '2026-08-10T07:30:00.000Z',
}

const visit = {
  ...appointment,
  services: [
    ...appointment.services,
    { serviceLabel: 'Épilation au fil — Sourcils', timeLabel: '09:30' },
  ],
  endsAt: '2026-08-10T08:00:00.000Z',
}

describe('appointment confirmation helpers', () => {
  it('creates human-readable details without a technical identifier', () => {
    const details = createAppointmentDetails([appointment])

    expect(details).toContain('Soin : Soins visage — Soin visage bio\n')
    expect(details).toContain(`Horaire : ${appointment.dateLabel}`)
    expect(details).toContain(`Adresse : ${contact.address}`)
    expect(details).toContain(`Téléphone : ${contact.phone}`)
    expect(details).not.toContain('UID')
    expect(details).not.toContain('appointment-id')
  })

  it('lists each service of a visit with its own time', () => {
    expect(createAppointmentDetails([visit])).toContain(
      '\n08:00 Soins visage — Soin visage bio\n09:30 Épilation au fil — Sourcils\n',
    )
  })

  it('lists every date, and the address once', () => {
    const details = createAppointmentDetails([
      visit,
      { ...appointment, dateLabel: 'mardi 11 août 2026 à 08:00' },
    ])
    expect(details).toContain(
      `09:30 Épilation au fil — Sourcils\nHoraire : ${visit.dateLabel}\n\nSoin : Soins visage — Soin visage bio\nHoraire : mardi 11 août 2026 à 08:00\n\nAdresse : `,
    )
    expect(details.split(contact.address)).toHaveLength(2)
  })

  it('creates one Google Calendar event for the whole visit', () => {
    const { searchParams } = new URL(createGoogleCalendarUrl(visit))
    expect(searchParams.get('text')).toBe(
      `Soins visage — Soin visage bio + Épilation au fil — Sourcils — ${contact.name}`,
    )
    expect(searchParams.get('dates')).toBe('20260810T060000Z/20260810T080000Z')
  })

  it('creates a pre-filled Google Calendar event in UTC', () => {
    const url = new URL(createGoogleCalendarUrl(appointment))

    expect(url.origin).toBe('https://calendar.google.com')
    expect(url.pathname).toBe('/calendar/render')
    expect(url.searchParams.get('action')).toBe('TEMPLATE')
    expect(url.searchParams.get('text')).toBe(
      `Soins visage — Soin visage bio — ${contact.name}`,
    )
    expect(url.searchParams.get('dates')).toBe(
      '20260810T060000Z/20260810T073000Z',
    )
    expect(url.searchParams.get('location')).toBe(contact.address)
  })
})
