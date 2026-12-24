import { describe, expect, it } from 'vitest'
import { type ActivityRow, describeActivity } from '@/lib/admin/activity'

const row = (overrides: Partial<ActivityRow>): ActivityRow => ({
  id: 'audit:1',
  createdAt: '2026-08-09T08:00:00.000Z',
  event: null,
  activity: null,
  request: null,
  appointment: null,
  customer: null,
  serviceExists: false,
  ...overrides,
})

describe('describeActivity', () => {
  it('présente une réservation enrichie avec son horaire, son auteur et un lien', () => {
    const item = describeActivity(
      row({
        event: {
          actorType: 'CUSTOMER',
          entityType: 'APPOINTMENT',
          entityId: 'rdv',
          entityLabel: 'Soin éclat',
          action: 'RESCHEDULED',
          changes: {
            before: { startsAt: '2026-08-10T06:00:00.000Z' },
            after: { startsAt: '2026-08-11T07:00:00.000Z' },
          },
        },
        activity: {
          type: 'RESCHEDULED',
          name: 'Léa Müller',
          serviceName: 'Soin éclat',
          startsAt: '2026-08-11T07:00:00.000Z',
          previousStartsAt: '2026-08-10T06:00:00.000Z',
        },
        appointment: { id: 'rdv', name: 'Léa Müller', categoryName: 'Visage' },
      }),
    )
    expect(item.title).toBe('Rendez-vous déplacé')
    expect(item.actor).toBe('Depuis le site')
    expect(item.subject).toBe('Léa Müller, Visage — Soin éclat')
    expect(item.details[0]).toMatch(/^Nouvel horaire : /)
    expect(item.details[1]).toMatch(/^Ancien horaire : /)
    expect(item.details.some(detail => detail.startsWith('Horaire :'))).toBe(
      false,
    )
    expect(item.href).toBe('/admin/appointments/rdv')
  })

  it('traduit un changement de statut fait par Arzu', () => {
    const item = describeActivity(
      row({
        event: {
          actorType: 'ADMIN',
          entityType: 'APPOINTMENT',
          entityId: 'rdv',
          entityLabel: 'Soin',
          action: 'UPDATED',
          changes: {
            before: { status: 'CONFIRMED' },
            after: { status: 'NO_SHOW' },
          },
        },
      }),
    )
    expect(item.actor).toBe('Arzu')
    expect(item.details).toContain('Statut : Confirmé → Absence')
    // Rendez-vous disparu : pas de lien vers une fiche absente.
    expect(item.href).toBeNull()
  })

  it('raconte le renvoi d’un e-mail sur son rendez-vous', () => {
    const item = describeActivity(
      row({
        event: {
          actorType: 'ADMIN',
          entityType: 'APPOINTMENT',
          entityId: 'rdv',
          entityLabel: 'Soin',
          action: 'EMAIL_RESENT',
          changes: {
            before: {},
            after: {
              startsAt: '2026-08-10T06:00:00.000Z',
              emailKind: 'BOOKING_RESCHEDULED',
            },
          },
        },
        appointment: { id: 'rdv', name: 'Léa Müller', categoryName: 'Visage' },
      }),
    )
    expect(item.title).toBe('E-mail renvoyé')
    expect(item.details).toContain('Message : Rendez-vous déplacé')
    expect(item.href).toBe('/admin/appointments/rdv')
  })

  it('retire le lien d’une prestation supprimée et garde une activité orpheline', () => {
    expect(
      describeActivity(
        row({
          event: {
            actorType: 'ADMIN',
            entityType: 'SERVICE',
            entityId: 'svc',
            entityLabel: 'Soin',
            action: 'UPDATED',
            changes: {
              before: { priceCents: 9000 },
              after: { priceCents: 9500 },
            },
          },
        }),
      ),
    ).toMatchObject({
      href: null,
      details: ['Prix : 90\u00a0CHF → 95\u00a0CHF'],
    })
    expect(
      describeActivity(
        row({
          id: 'activity:1',
          activity: {
            type: 'CANCELLED',
            name: 'Coordonnées effacées',
            serviceName: 'Soin',
            startsAt: '2026-08-10T06:00:00.000Z',
            previousStartsAt: null,
          },
        }),
      ),
    ).toMatchObject({
      title: 'Rendez-vous annulé',
      actor: 'Depuis le site',
      href: null,
    })
  })
})
