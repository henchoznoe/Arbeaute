import { describe, expect, it } from 'vitest'
import { createQueue } from '@/lib/analytics/queue'

const recorder = () => {
  const seen: string[] = []
  return { seen, say: (word: string) => seen.push(word) }
}
type Target = ReturnType<typeof recorder>

describe('createQueue', () => {
  it('envoie à l’ouverture, dans l’ordre, ce qui attendait', () => {
    const queue = createQueue<Target>(5)
    const target = recorder()
    queue.push(to => to.say('un'))
    queue.push(to => to.say('deux'))
    expect(target.seen).toEqual([])
    queue.open(target)
    expect(target.seen).toEqual(['un', 'deux'])
  })

  it('envoie aussitôt une fois ouverte', () => {
    const queue = createQueue<Target>(5)
    const target = recorder()
    queue.open(target)
    queue.push(to => to.say('un'))
    expect(target.seen).toEqual(['un'])
  })

  it('ignore ce qui dépasse la limite', () => {
    const queue = createQueue<Target>(2)
    const target = recorder()
    for (const word of ['un', 'deux', 'trois']) queue.push(to => to.say(word))
    queue.open(target)
    expect(target.seen).toEqual(['un', 'deux'])
  })

  it('ne garde ni n’appelle plus rien une fois fermée', () => {
    const queue = createQueue<Target>(5)
    const target = recorder()
    queue.push(to => to.say('avant'))
    queue.close()
    queue.push(to => to.say('après'))
    queue.open(target)
    expect(target.seen).toEqual([])
  })

  it('n’arrête pas l’écran ni la suite quand un appel échoue', () => {
    const queue = createQueue<Target>(5)
    const target = recorder()
    const fail = () => {
      throw new Error('PostHog')
    }
    queue.push(fail)
    queue.push(to => to.say('suite'))
    expect(() => queue.open(target)).not.toThrow()
    expect(() => queue.push(fail)).not.toThrow()
    expect(target.seen).toEqual(['suite'])
  })
})
