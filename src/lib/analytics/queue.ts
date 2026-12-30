type Call<T> = (target: T) => void

/**
 * Garde les appels tant que PostHog n'est pas chargé, sans dépasser `limit`,
 * puis les transmet. Un appel qui échoue ne casse jamais l'écran.
 */
export const createQueue = <T>(limit: number) => {
  let waiting: Call<T>[] = []
  let target: T | null = null
  let closed = false

  const run = (call: Call<T>, to: T): void => {
    try {
      call(to)
    } catch {
      // Une mesure perdue ne regarde pas la personne.
    }
  }

  return {
    push: (call: Call<T>): void => {
      if (target) run(call, target)
      else if (!closed && waiting.length < limit) waiting.push(call)
    },
    open: (to: T): void => {
      if (closed) return
      target = to
      const calls = waiting
      waiting = []
      for (const call of calls) run(call, to)
    },
    close: (): void => {
      closed = true
      waiting = []
    },
  }
}
