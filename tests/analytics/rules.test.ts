import { describe, expect, it } from 'vitest'
import {
  cleanEvent,
  cleanOwnUrl,
  cleanUrl,
  pageRule,
} from '@/lib/analytics/rules'

const o = 'https://www.arbeaute-bulle.ch'
const id = 'c0123456789abcdefghijklmn'

describe('pageRule', () => {
  it.each([
    '/',
    '/prestations',
    '/prestations/',
    '/prestations/laser',
    '/forfaits',
    '/institut',
    '/contact',
    '/mentions-legales',
    '/conditions-generales',
    '/politique-de-confidentialite',
    '/reservation',
    '/reservation?service=laser',
    '/reservation?type=forfait',
    '/reservation?forfait=x',
  ])('mesure et enregistre %s', path => {
    expect(pageRule(new URL(path, o), false)).toEqual({
      capture: 'all',
      record: true,
    })
  })

  it.each([
    '/reservation?type=mon-forfait',
    '/reservation?utiliserForfait=abc',
    '/mes-rendez-vous',
    '/adresse-inconnue',
    '/prestations/a/b',
  ])('n’enregistre jamais %s', path => {
    expect(pageRule(new URL(path, o), false)).toEqual({
      capture: 'named',
      record: false,
    })
  })

  it.each(['/admin', '/admin/customers/abc'])(
    'ne garde que les erreurs de %s',
    path => {
      expect(pageRule(new URL(path, o), false)).toEqual({
        capture: 'errors',
        record: false,
      })
    },
  )

  it('ne garde que les erreurs d’un appareil de l’équipe', () => {
    expect(pageRule(new URL('/', o), true)).toEqual({
      capture: 'errors',
      record: false,
    })
  })
})

describe('cleanUrl', () => {
  it.each([
    [
      `${o}/reservation?service=laser&token=x&utm_source=ig#a`,
      `${o}/reservation?service=laser&utm_source=ig`,
    ],
    [
      `${o}/reservation?type=mon-forfait&utiliserForfait=${id}`,
      `${o}/reservation?type=mon-forfait`,
    ],
    [`${o}/admin/customers/${id}?q=Marie`, `${o}/admin/customers/:id`],
    [`/api/me/appointments/${id}/move`, '/api/me/appointments/:id/move'],
    [
      `${o}/prestations/epilation-dielectrique-a-la-minute`,
      `${o}/prestations/epilation-dielectrique-a-la-minute`,
    ],
  ])('nettoie %s', (value, expected) => {
    expect(cleanUrl(value)).toBe(expected)
  })
})

describe('cleanOwnUrl', () => {
  it('nettoie l’adresse complète que l’enregistreur donne à un lien #', () => {
    expect(
      cleanOwnUrl(`${o}/reservation?service=laser&token=x#contenu`, o),
    ).toBe(`${o}/reservation?service=laser`)
  })

  it.each(['https://www.google.com/?q=laser', 'M2 46H88', '/ min', ''])(
    'laisse « %s »',
    value => {
      expect(cleanOwnUrl(value, o)).toBe(value)
    },
  )
})

describe('cleanEvent', () => {
  const on = (
    path: string,
    event: string,
    properties: Record<string, unknown> = {},
  ): { event: string; properties: Record<string, unknown> } => ({
    event,
    properties: { $current_url: `${o}${path}`, ...properties },
  })

  it.each(['$autocapture', '$$heatmap', '$dead_click', '$rageclick'])(
    'jette %s dans « Mes rendez-vous »',
    event => {
      expect(cleanEvent(on('/mes-rendez-vous', event), o, false)).toBeNull()
      expect(cleanEvent(on('/contact', event), o, false)).not.toBeNull()
    },
  )

  it.each([
    '$exception',
    '$pageview',
    '$pageleave',
    '$opt_in',
    'rendez_vous_deplace',
  ])('garde %s dans « Mes rendez-vous »', event => {
    expect(cleanEvent(on('/mes-rendez-vous', event), o, false)).not.toBeNull()
  })

  it('ne laisse passer que les erreurs de l’admin et de l’équipe', () => {
    for (const [path, team] of [
      ['/admin', false],
      ['/', true],
    ] as const) {
      expect(cleanEvent(on(path, '$exception'), o, team)).not.toBeNull()
      expect(cleanEvent(on(path, '$pageview'), o, team)).toBeNull()
      expect(cleanEvent(on(path, 'reservation_etape'), o, team)).toBeNull()
    }
  })

  it('rend un enregistrement intact, sauf pour l’équipe', () => {
    const snapshot = on(`/admin/customers/${id}`, '$snapshot')
    expect(cleanEvent(snapshot, o, false)).toBe(snapshot)
    expect(cleanEvent(snapshot, o, true)).toBeNull()
  })

  it('lit l’adresse de l’événement avant celle de la page', () => {
    const event = on('/contact', '$autocapture')
    expect(cleanEvent(event, `${o}/mes-rendez-vous`, false)).not.toBeNull()
    const nameless = { event: '$autocapture', properties: {} }
    expect(cleanEvent(nameless, `${o}/mes-rendez-vous`, false)).toBeNull()
  })

  it('décide avant de nettoyer', () => {
    const event = on(`/reservation?utiliserForfait=${id}`, '$autocapture')
    expect(cleanEvent(event, o, false)).toBeNull()
  })

  it('nettoie les adresses du site à toute profondeur', () => {
    const dirty = `${o}/reservation?utiliserForfait=${id}`
    const event = {
      event: '$exception',
      properties: {
        $current_url: dirty,
        $session_entry_url: `${o}/?token=x`,
        $referrer: 'https://www.google.com/?q=laser',
        texte: '/ min',
        list: [{ [dirty]: [`/api/me/packages/${id}`, 3, null] }],
      },
    }
    expect(cleanEvent(event, o, false)?.properties).toEqual({
      $current_url: `${o}/reservation`,
      $session_entry_url: `${o}/`,
      $referrer: 'https://www.google.com/?q=laser',
      texte: '/ min',
      list: [{ [`${o}/reservation`]: ['/api/me/packages/:id', 3, null] }],
    })
  })

  it('retire des cartes de chaleur les pages privées', () => {
    const event = on('/contact', '$$heatmap', {
      $heatmap_data: {
        [`${o}/contact`]: [{ x: 1 }],
        [`${o}/mes-rendez-vous`]: [{ x: 2 }],
      },
    })
    expect(cleanEvent(event, o, false)?.properties.$heatmap_data).toEqual({
      [`${o}/contact`]: [{ x: 1 }],
    })
  })
})
