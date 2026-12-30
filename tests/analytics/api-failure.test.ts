import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { reportApiFailure } from '@/lib/analytics'
import { apiGet, apiSend } from '@/lib/api/client'

vi.mock('@/lib/analytics', () => ({ reportApiFailure: vi.fn() }))

const respond = (body: string, status: number) =>
  vi.stubGlobal(
    'fetch',
    vi.fn(async () => new Response(body, { status })),
  )

describe('les pannes de l’API', () => {
  beforeEach(() => vi.mocked(reportApiFailure).mockClear())
  afterEach(() => vi.unstubAllGlobals())

  it('signale une erreur 500 sans changer la réponse', async () => {
    respond('{"ok":false,"message":"Panne"}', 500)
    expect(await apiSend('/api/bookings', {})).toEqual({
      ok: false,
      message: 'Panne',
    })
    expect(vi.mocked(reportApiFailure).mock.calls).toEqual([
      ['POST', '/api/bookings', 500],
    ])
  })

  it('signale une réponse illisible une seule fois', async () => {
    respond('<html>Bad gateway</html>', 502)
    expect(await apiSend('/api/session', undefined, 'DELETE')).toBeNull()
    expect(vi.mocked(reportApiFailure).mock.calls).toEqual([
      ['DELETE', '/api/session', 502],
    ])
  })

  it('signale aussi une lecture en panne', async () => {
    respond('{}', 500)
    expect(await apiGet('/api/me')).toBeNull()
    expect(vi.mocked(reportApiFailure).mock.calls).toEqual([
      ['GET', '/api/me', 500],
    ])
  })

  // 503 : la page de maintenance pendant une mise en ligne.
  it.each([400, 401, 404, 409, 429, 503])(
    'ne signale pas un statut %i',
    async status => {
      respond('{}', status)
      await apiSend('/api/bookings', {})
      await apiGet('/api/me')
      expect(reportApiFailure).not.toHaveBeenCalled()
    },
  )

  it('ne signale pas une panne de réseau', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn(async () => {
        throw new TypeError('Failed to fetch')
      }),
    )
    expect(await apiSend('/api/bookings', {})).toBeNull()
    expect(await apiGet('/api/me')).toBeNull()
    expect(reportApiFailure).not.toHaveBeenCalled()
  })
})
