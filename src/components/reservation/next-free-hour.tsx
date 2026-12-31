import { useEffect, useState } from 'react'
import { getNextPublicAvailableSlot } from '@/lib/actions/reservation'
import type { NextAvailableSlot } from '@/lib/reservation/availability'
import { formatCalendarDayTitle } from '@/lib/reservation/calendar-view'
import { getLocalDateKey } from '@/lib/reservation/time'

/**
 * « Prochaine heure libre », lue à chaque visite et jamais gardée : une heure
 * périmée ferait venir pour rien. La ligne garde sa place pendant la lecture, et
 * reste vide si l'API ne répond pas.
 */
export const NextFreeHour = ({
  serviceId,
}: Readonly<{ serviceId: string }>) => {
  const [next, setNext] = useState<NextAvailableSlot | null>(null)

  useEffect(() => {
    let current = true
    setNext(null)
    getNextPublicAvailableSlot({ serviceId }, getLocalDateKey(new Date())).then(
      found => {
        if (current) setNext(found ?? null)
      },
    )
    return () => {
      current = false
    }
  }, [serviceId])

  return (
    <p aria-live="polite" className="mt-6 min-h-7 text-lg">
      {next ? (
        <>
          Prochaine heure libre :{' '}
          <span className="font-medium">
            {formatCalendarDayTitle(next.dateKey, true)} à {next.slot.label}
          </span>
        </>
      ) : null}
    </p>
  )
}
