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
  signIn: null,
  group: [],
  ...overrides,
})

describe('describeActivity', () => {
  it('présente une réservation enrichie avec son horaire, son auteur et un lien', () => {
    const item = describeActivity(
      row({
        event: {
          actorType: 'CUSTOMER',
          actorId: null,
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
    expect(item.actor).toBe('le site')
    expect(item.subject).toBe('Léa Müller, Visage — Soin éclat')
    expect(item.details[0]).toMatch(/^Nouvel horaire : /)
    expect(item.details[1]).toMatch(/^Ancien horaire : /)
    expect(item.details.some(detail => detail.startsWith('Horaire :'))).toBe(
      false,
    )
    expect(item.href).toBe('/admin/appointments/rdv')
  })

  it('traduit un changement de statut fait par l’institut', () => {
    const item = describeActivity(
      row({
        event: {
          actorType: 'ADMIN',
          actorId: 'admin',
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
    expect(item.actor).toBe('l’institut')
    expect(item.details).toContain('Statut : Confirmé → Absence')
    // Rendez-vous disparu : pas de lien vers une fiche absente.
    expect(item.href).toBeNull()
  })

  const visit = (action: string, previous: boolean) =>
    describeActivity(
      row({
        event: {
          actorType: 'ADMIN',
          actorId: 'admin',
          entityType: 'APPOINTMENT',
          entityId: 'rdv',
          entityLabel: 'Soin',
          action,
          changes: {
            before: { startsAt: '2026-08-10T06:00:00.000Z' },
            after: {
              startsAt: previous
                ? '2026-08-11T12:00:00.000Z'
                : '2026-08-10T06:00:00.000Z',
            },
          },
        },
        appointment: { id: 'rdv', name: 'Léa Müller', categoryName: 'Visage' },
        group: [
          {
            serviceName: 'Soin',
            categoryName: 'Visage',
            startsAt: previous
              ? '2026-08-11T12:00:00.000Z'
              : '2026-08-10T06:00:00.000Z',
            previousStartsAt: previous ? '2026-08-10T06:00:00.000Z' : null,
          },
          {
            serviceName: 'Cils',
            categoryName: 'Visage',
            startsAt: previous
              ? '2026-08-11T12:30:00.000Z'
              : '2026-08-10T06:30:00.000Z',
            previousStartsAt: previous ? '2026-08-10T06:30:00.000Z' : null,
          },
        ],
      }),
    )

  it('réunit les soins d’une visite déplacée', () => {
    const item = visit('RESCHEDULED', true)
    expect(item.title).toBe('Rendez-vous déplacé')
    expect(item.subject).toBe('Léa Müller, 2 soins')
    expect(item.details).toHaveLength(4)
    expect(item.details[0]).toMatch(/^Nouvel horaire : .*14:00/)
    expect(item.details[1]).toMatch(/^Ancien horaire : .*08:00/)
    expect(item.details.slice(2)).toEqual([
      'Visage — Soin, 14:00',
      'Visage — Cils, 14:30',
    ])
  })

  it('réunit les soins d’une visite annulée', () => {
    const item = visit('CANCELLED', false)
    expect(item.subject).toBe('Léa Müller, 2 soins')
    expect(item.details).toHaveLength(3)
    expect(item.details[0]).toMatch(/^Rendez-vous : .*08:00/)
    expect(item.details.slice(1)).toEqual([
      'Visage — Soin, 08:00',
      'Visage — Cils, 08:30',
    ])
  })

  it('nomme la liste téléchargée', () => {
    expect(
      describeActivity(
        row({
          event: {
            actorType: 'ADMIN',
            actorId: 'admin',
            entityType: 'EXPORT',
            entityId: 'appointments',
            entityLabel: 'Rendez-vous 2026',
            action: 'DOWNLOADED',
            changes: null,
          },
        }),
      ),
    ).toMatchObject({
      title: 'Liste téléchargée',
      subject: 'Rendez-vous 2026',
      href: null,
    })
  })

  it('raconte le renvoi d’un e-mail sur son rendez-vous', () => {
    const item = describeActivity(
      row({
        event: {
          actorType: 'ADMIN',
          actorId: 'admin',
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
            actorId: 'admin',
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
      actor: 'le site',
      href: null,
    })
  })

  it('nomme la personne, et garde les lignes d’avant sans prénom', () => {
    const actorOf = (actorType: string, actorId: string | null) =>
      describeActivity(
        row({
          event: {
            actorType,
            actorId,
            entityType: 'BOOKING_SETTINGS',
            entityId: 'default',
            entityLabel: null,
            action: 'UPDATED',
            changes: null,
          },
        }),
      ).actor
    expect(actorOf('ADMIN', 'arzu')).toBe('Arzu')
    expect(actorOf('ADMIN', 'noe')).toBe('Noé')
    expect(actorOf('ADMIN', 'admin')).toBe('l’institut')
    expect(actorOf('CUSTOMER', null)).toBe('le site')
  })

  it('raconte les connexions, sans attribuer un essai raté', () => {
    const signIn = (
      outcome: string,
      device: string | null = null,
      attempts = 1,
    ) => {
      const { title, actor, subject, href } = describeActivity(
        row({
          id: 'sign-in:1',
          signIn: { account: 'noe', outcome, device, attempts },
        }),
      )
      return [title, actor, subject, href]
    }
    expect(signIn('SIGNED_IN', 'iPhone')).toEqual([
      'Connexion',
      'Noé',
      'iPhone',
      null,
    ])
    expect(signIn('SIGNED_OUT')).toEqual([
      'Déconnexion',
      'Noé',
      'Appareil inconnu',
      null,
    ])
    expect(signIn('FAILED', 'Windows', 4)).toEqual([
      '4 essais de connexion ratés',
      null,
      'Pour Noé, Windows',
      null,
    ])
    expect(signIn('FAILED', 'Mac')[0]).toBe('Essai de connexion raté')
  })
})
