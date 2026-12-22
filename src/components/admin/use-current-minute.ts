import { useEffect, useState } from 'react'
import { formatSlotTime } from '@/lib/reservation/time'

const read = (): number => {
  const [hour, minute] = formatSlotTime(new Date()).split(':').map(Number)
  return hour * 60 + minute
}

/** La minute du jour à l'institut, relue toutes les minutes pour le fil de l'heure. */
export const useCurrentMinute = (): number => {
  const [minute, setMinute] = useState(read)
  useEffect(() => {
    const interval = window.setInterval(() => setMinute(read()), 60_000)
    return () => window.clearInterval(interval)
  }, [])
  return minute
}
