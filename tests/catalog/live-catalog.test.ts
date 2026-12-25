import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

/** Le module garde la dernière lecture : chaque test repart d'un module neuf. */
describe('catalogue en direct', () => {
  const respond = vi.fn()

  beforeEach(() => {
    vi.resetModules()
    vi.useFakeTimers()
    respond.mockReset()
    vi.stubGlobal('fetch', respond)
  })
  afterEach(() => {
    vi.useRealTimers()
    vi.unstubAllGlobals()
  })

  const catalog = (name: string) =>
    new Response(JSON.stringify({ categories: [{ name }] }))
  const names = async () => {
    const { liveOr } = await import('@/lib/catalog/live-catalog')
    return liveOr(
      found => found.categories.map(category => category.name),
      async () => ['build'],
    )
  }

  it('relit le catalogue, une seule fois pour des pages qui se suivent', async () => {
    respond.mockImplementation(async () => catalog('en direct'))
    expect(await names()).toEqual(['en direct'])
    expect(await names()).toEqual(['en direct'])
    expect(respond).toHaveBeenCalledTimes(1)
  })

  it('voit un changement trente secondes plus tard', async () => {
    respond.mockImplementationOnce(async () => catalog('avant'))
    respond.mockImplementationOnce(async () => catalog('après'))
    expect(await names()).toEqual(['avant'])
    vi.advanceTimersByTime(30_000)
    expect(await names()).toEqual(['après'])
  })

  it('garde la page du build si l’API échoue, puis réessaie', async () => {
    respond.mockImplementationOnce(
      async () => new Response('', { status: 500 }),
    )
    respond.mockImplementationOnce(async () => catalog('en direct'))
    expect(await names()).toEqual(['build'])
    expect(await names()).toEqual(['en direct'])
  })

  it('n’attend pas une API qui ne répond plus', async () => {
    respond.mockImplementation(() => new Promise(() => undefined))
    const shown = names()
    await vi.advanceTimersByTimeAsync(5_000)
    expect(await shown).toEqual(['build'])
  })
})
