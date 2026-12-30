import { afterEach, describe, expect, it, vi } from 'vitest'
import { deleteWeeklyAvailability } from '@/lib/actions/admin-agenda'

vi.mock('@/lib/analytics', () => ({ reportApiFailure: vi.fn() }))

describe('un horaire qui ne s’enregistre pas', () => {
  afterEach(() => vi.unstubAllGlobals())

  it.each([
    ['{"ok":false,"error":"overlap-range"}', 409, 'overlap-range'],
    // Sans code, l'écran accuserait la saisie.
    ['{"ok":false,"message":"Panne"}', 500, 'failed'],
    ['<html>Maintenance</html>', 503, 'network'],
  ])('%s', async (body, status, error) => {
    vi.stubGlobal(
      'fetch',
      vi.fn(async () => new Response(body, { status })),
    )
    expect(await deleteWeeklyAvailability('id')).toEqual({ ok: false, error })
  })
})
