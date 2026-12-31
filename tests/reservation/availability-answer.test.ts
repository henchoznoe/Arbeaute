import { afterEach, describe, expect, it, vi } from 'vitest'
import {
  getCustomerMoveWeekAvailability,
  getNextCustomerMoveAvailableSlot,
  getNextPublicAvailableSlot,
  getPublicWeekAvailability,
} from '@/lib/actions/reservation'

vi.mock('@/lib/analytics', () => ({
  reportApiFailure: vi.fn(),
  track: vi.fn(),
}))

const answer = (body: string, status = 200) =>
  vi.stubGlobal(
    'fetch',
    vi.fn(async () => new Response(body, { status })),
  )

const read = () =>
  Promise.all([
    getPublicWeekAvailability({ services: 'svc' }, '2026-08-10'),
    getCustomerMoveWeekAvailability('rdv', '2026-08-10'),
    getNextPublicAvailableSlot({ services: 'svc' }, '2026-08-10'),
    getNextCustomerMoveAvailableSlot('rdv', '2026-08-10'),
  ])

// Confondre les deux effacerait l'heure choisie, ou annoncerait « rien de libre ».
describe('une panne n’est pas un calendrier vide', () => {
  afterEach(() => vi.unstubAllGlobals())

  it('rend une réponse vide telle quelle', async () => {
    answer('{"days":{},"next":null}')
    expect(await read()).toEqual([
      { days: {}, visit: null },
      { days: {}, next: null },
      null,
      { days: {}, next: null },
    ])
  })

  it('dit qu’aucune réponse n’est venue', async () => {
    answer('{"ok":false,"message":"Panne"}', 500)
    expect(await read()).toEqual([null, undefined, undefined, undefined])
    vi.stubGlobal(
      'fetch',
      vi.fn(async () => {
        throw new TypeError('Failed to fetch')
      }),
    )
    expect(await read()).toEqual([null, undefined, undefined, undefined])
  })

  it('dit pourquoi un rendez-vous ne se déplace pas', async () => {
    answer('{"ok":false,"message":"Votre session a expiré."}', 401)
    const refused = { refused: 'Votre session a expiré.' }
    expect(await getCustomerMoveWeekAvailability('rdv', '2026-08-10')).toEqual(
      refused,
    )
    expect(await getNextCustomerMoveAvailableSlot('rdv', '2026-08-10')).toEqual(
      refused,
    )
  })
})
